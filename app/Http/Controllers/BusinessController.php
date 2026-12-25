<?php

namespace App\Http\Controllers;

use App\Business;
use App\Currency;
use App\Notifications\TestEmailNotification;
use App\System;
use App\TaxRate;
use App\Unit;
use App\User;
use App\Utils\BusinessUtil;
use App\Utils\ModuleUtil;
use App\Utils\RestaurantUtil;
use Carbon\Carbon;
use DateTimeZone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use App\Rules\ReCaptcha;
use Illuminate\Support\Facades\Validator;

class BusinessController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | BusinessController
    |--------------------------------------------------------------------------
    |
    | This controller handles the registration of new business/business as well as their
    | validation and creation.
    |
    */

    /**
     * All Utils instance.
     */
    protected $businessUtil;

    protected $restaurantUtil;

    protected $moduleUtil;

    protected $mailDrivers;

    /**
     * Constructor
     *
     * @param  ProductUtils  $product
     * @return void
     */
    public function __construct(BusinessUtil $businessUtil, RestaurantUtil $restaurantUtil, ModuleUtil $moduleUtil)
    {
        $this->businessUtil = $businessUtil;
        $this->moduleUtil = $moduleUtil;

        $this->theme_colors = [
            'primary' => 'Blue',
            'indigo'  => 'Indigo',
            'violet'  => 'Violet',
            'purple'  => 'Purple',
            'teal'    => 'Teal',
            'emerald' => 'Emerald',
            'green'   => 'Green',
            'sky'     => 'Sky',
            'pink'    => 'Pink',
            'rose'    => 'Rose',
            'red'     => 'Red',
            'orange'  => 'Orange',
            'yellow'  => 'Yellow',
            'slate'   => 'Slate',
        ];

        $this->mailDrivers = [
            'smtp' => 'SMTP',
            // 'sendmail' => 'Sendmail',
            // 'mailgun' => 'Mailgun',
            // 'mandrill' => 'Mandrill',
            // 'ses' => 'SES',
            // 'sparkpost' => 'Sparkpost'
        ];
    }

    /**
     * Shows registration form
     *
     * @return \Illuminate\Http\Response
     */
    public function getRegister()
    {
        if (! config('constants.allow_registration')) {
            return redirect('/');
        }

        $currencies = $this->businessUtil->allCurrencies();

        $timezone_list = $this->businessUtil->allTimeZones();

        $months = [];
        for ($i = 1; $i <= 12; $i++) {
            $months[$i] = __('business.months.'.$i);
        }

        $accounting_methods = $this->businessUtil->allAccountingMethods();
        $package_id = request()->package;

        $packages = collect();
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('packages')) {
                $packages = DB::table('packages')
                    ->where('is_active', 1)
                    ->where(function ($q) {
                        $q->where('is_private', 0)->orWhereNull('is_private');
                    })
                    ->orderBy('sort_order')
                    ->orderBy('price')
                    ->get();
            }
        } catch (\Throwable $e) {
            $packages = collect();
        }

        // Bot-protection math challenge (session-verified, zero third-party keys required)
        $captchaA = random_int(2, 9);
        $captchaB = random_int(1, 9);
        session([
            'register_captcha_sum' => $captchaA + $captchaB,
            'register_form_loaded_at' => now()->timestamp,
        ]);

        $business_types = [
            'retail'     => 'Retail / General Store',
            'salon'      => 'Salon & Spa (Appointments & Staff)',
            'clinic'     => 'Clinic / Medical Center',
            'repair'     => 'Repair Shop / Electronics Service',
            'restaurant' => 'Restaurant / Cafe (Tables & KOT)',
            'wholesale'  => 'Wholesale / B2B Distribution',
        ];

        $system_settings = System::getProperties(['superadmin_enable_register_tc', 'superadmin_register_tc'], true);

        return view('business.register', compact(
            'currencies',
            'timezone_list',
            'months',
            'accounting_methods',
            'package_id',
            'packages',
            'business_types',
            'captchaA',
            'captchaB',
            'system_settings'
        ));
    }

    /**
     * Send an activation notification email to the platform owner / license administrator.
     */
    protected function notifyAdminOfNewMerchant(Business $business, User $owner, $packageId = null): void
    {
        try {
            $adminEmail = env('ADMIN_NOTIFICATION_EMAIL')
                ?: System::getProperty('email')
                ?: config('mail.from.address');

            if (empty($adminEmail)) {
                return;
            }

            $planName = 'Free / Default';
            if (! empty($packageId) && \Illuminate\Support\Facades\Schema::hasTable('packages')) {
                $pkg = DB::table('packages')->where('id', (int) $packageId)->first(['name', 'price']);
                if ($pkg) {
                    $planName = $pkg->name . ((float) $pkg->price <= 0 ? ' (Free)' : (' (' . $pkg->price . ')'));
                }
            }

            $body = "New VendifyERP Merchant Registration — Activation / Review\n"
                . "===========================================================\n"
                . "Business Name:  {$business->name}\n"
                . "POS Tenant ID:  {$business->tenant_uuid}\n"
                . "Business Type:  {$business->business_type}\n"
                . "Selected Plan:  {$planName}\n"
                . "Owner Name:     " . trim($owner->first_name . ' ' . $owner->last_name) . "\n"
                . "Owner Email:    " . ($owner->email ?: 'N/A') . "\n"
                . "Username:       {$owner->username}\n"
                . "Review & Activate: " . url('/superadmin/business') . "\n";

            \Illuminate\Support\Facades\Mail::raw($body, function ($message) use ($adminEmail, $business) {
                $message->to($adminEmail)
                    ->subject('[VendifyERP] New Merchant Signup: ' . $business->name);
            });
        } catch (\Throwable $e) {
            \Log::warning('Admin new-merchant notification failed: ' . $e->getMessage());
        }
    }

    /**
     * Send a Welcome email to the newly registered merchant with their workspace
     * details, POS Tenant ID, sign-in link, and links to the accepted legal policies.
     */
    protected function sendWelcomeEmailToMerchant(Business $business, User $owner, $packageId = null): void
    {
        try {
            if (empty($owner->email)) {
                return;
            }

            $planName = 'Free Plan';
            if (! empty($packageId) && \Illuminate\Support\Facades\Schema::hasTable('packages')) {
                $pkg = DB::table('packages')->where('id', (int) $packageId)->first(['name', 'price']);
                if ($pkg) {
                    $planName = $pkg->name . ((float) $pkg->price <= 0 ? ' (Free)' : (' (' . $pkg->price . ')'));
                }
            }

            $ownerName = trim($owner->first_name . ' ' . $owner->last_name) ?: $owner->username;
            $loginUrl = route('login');
            $posUrl = url('/vendify-pos/');
            $termsUrl = route('legal.terms');
            $privacyUrl = route('legal.privacy');
            $programUrl = route('legal.program');

            $body = "Hello {$ownerName},\n\n"
                . "Welcome to VendifyERP! Your merchant account for \"{$business->name}\" has been created successfully.\n\n"
                . "Your Account Summary\n"
                . "-----------------------------------------------------------\n"
                . "Business Name:   {$business->name}\n"
                . "Business Type:   " . ucfirst((string) ($business->business_type ?: 'retail')) . "\n"
                . "Selected Plan:   {$planName}\n"
                . "Username:        {$owner->username}\n"
                . "POS Tenant ID:   {$business->tenant_uuid}\n\n"
                . "Next Steps\n"
                . "-----------------------------------------------------------\n"
                . "1. Sign in to your ERP dashboard: {$loginUrl}\n"
                . "2. Launch Vendify Web POS:        {$posUrl}\n"
                . "   (Use your POS Tenant ID above together with your username/email & password.)\n\n"
                . "Legal & Program Policies (Accepted upon registration)\n"
                . "-----------------------------------------------------------\n"
                . "- Terms & Conditions: {$termsUrl}\n"
                . "- Privacy Policy:     {$privacyUrl}\n"
                . "- Program Policy:     {$programUrl}\n\n"
                . "If you have any questions, reply to this email or contact support@arksoftsolutions.com.\n\n"
                . "Best regards,\n"
                . "The VendifyERP Team — Arksoft Solutions\n";

            \Illuminate\Support\Facades\Mail::raw($body, function ($message) use ($owner, $business) {
                $message->to($owner->email)
                    ->subject('Welcome to VendifyERP — ' . $business->name);
            });
        } catch (\Throwable $e) {
            \Log::warning('Merchant welcome email failed: ' . $e->getMessage());
        }
    }

    /**
     * Handles the registration of a new business and it's owner
     *
     * @return \Illuminate\Http\Response
     */
    public function postRegister(Request $request)
    {
        if (! config('constants.allow_registration')) {
            return redirect('/');
        }

        // ============ Bot Protection (Honeypot + Min-Time + Math Challenge) ============
        if (filled($request->input('company_fax_url'))) {
            return back()->withErrors(['bot_check' => 'Automated registration blocked.'])->withInput();
        }

        $loadedAt = (int) session('register_form_loaded_at', 0);
        if ($loadedAt > 0 && ! app()->environment('testing') && (now()->timestamp - $loadedAt) < 3) {
            return back()->withErrors(['bot_check' => 'Form submitted too quickly. Please review your details and try again.'])->withInput();
        }

        $expectedSum = session('register_captcha_sum');
        if ($expectedSum !== null) {
            $providedAnswer = trim((string) $request->input('human_verification_answer', ''));
            if ($providedAnswer === '' || (int) $providedAnswer !== (int) $expectedSum) {
                return back()
                    ->withErrors(['human_verification_answer' => 'Human verification answer is incorrect. Please try again.'])
                    ->withInput();
            }
        }

        $request->validate(
            [
                'name' => 'required|max:255',
                'business_type' => 'nullable|string|in:retail,salon,clinic,repair,restaurant,wholesale',
                'package_id' => 'nullable|integer',
                'currency_id' => 'required|numeric',
                'country' => 'required|max:255',
                'state' => 'required|max:255',
                'city' => 'required|max:255',
                'zip_code' => 'required|max:255',
                'landmark' => 'required|max:255',
                'time_zone' => 'required|max:255',
                'surname' => 'max:10',
                'email' => 'sometimes|nullable|email|unique:users|max:255',
                'first_name' => 'required|max:255',
                'username' => 'required|min:4|max:255|unique:users',
                'password' => 'required|min:4|max:255',
                'fy_start_month' => 'required',
                'accounting_method' => 'required',
                'accept_policies' => 'accepted',
            ],
            [
                'accept_policies.accepted' => 'You must agree to the Terms & Conditions, Privacy Policy, and Program Policy to create an account.',
                'name.required' => __('validation.required', ['attribute' => __('business.business_name')]),
                'currency_id.required' => __('validation.required', ['attribute' => __('business.currency')]),
                'country.required' => __('validation.required', ['attribute' => __('business.country')]),
                'state.required' => __('validation.required', ['attribute' => __('business.state')]),
                'city.required' => __('validation.required', ['attribute' => __('business.city')]),
                'zip_code.required' => __('validation.required', ['attribute' => __('business.zip_code')]),
                'landmark.required' => __('validation.required', ['attribute' => __('business.landmark')]),
                'time_zone.required' => __('validation.required', ['attribute' => __('business.time_zone')]),
                'email.email' => __('validation.email', ['attribute' => __('business.email')]),
                'email.unique' => __('validation.unique', ['attribute' => __('business.email')]),
                'first_name.required' => __('validation.required', ['attribute' => __('business.first_name')]),
                'username.required' => __('validation.required', ['attribute' => __('business.username')]),
                'username.min' => __('validation.min', ['attribute' => __('business.username')]),
                'password.required' => __('validation.required', ['attribute' => __('business.password')]),
                'password.min' => __('validation.min', ['attribute' => __('business.password')]),
                'fy_start_month.required' => __('validation.required', ['attribute' => __('business.fy_start_month')]),
                'accounting_method.required' => __('validation.required', ['attribute' => __('business.accounting_method')]),
            ]
        );

        if (
            config('constants.enable_recaptcha')
            && filled(config('constants.google_recaptcha_key'))
            && filled(config('constants.google_recaptcha_secret'))
        ) {
            $recaptcha_validator = Validator::make($request->all(), [
                'g-recaptcha-response' => ['required', new \App\Rules\ReCaptcha]
            ]);
            if ($recaptcha_validator->fails()) {
                return back()->withErrors($recaptcha_validator)->withInput();
            }
        }

        try {
            DB::beginTransaction();

            //Create owner.
            $owner_details = $request->only(['surname', 'first_name', 'last_name', 'username', 'email', 'password', 'language']);

            $owner_details['language'] = empty($owner_details['language']) ? config('app.locale') : $owner_details['language'];

            $user = User::create_user($owner_details);

            $business_details = $request->only(['name', 'start_date', 'currency_id', 'time_zone',
                'fy_start_month', 'accounting_method', 'tax_label_1', 'tax_number_1',
                'tax_label_2', 'tax_number_2', ]);

            $business_location = $request->only(['name', 'country', 'state', 'city', 'zip_code', 'landmark',
                'website', 'mobile', 'alternate_number', ]);

            //Create the business
            $business_details['owner_id'] = $user->id;
            if (! empty($business_details['start_date'])) {
                $business_details['start_date'] = Carbon::createFromFormat(config('constants.default_date_format'), $business_details['start_date'])->toDateString();
            }

            //upload logo
            $logo_name = $this->businessUtil->uploadFile($request, 'business_logo', 'business_logos', 'image');
            if (! empty($logo_name)) {
                $business_details['logo'] = $logo_name;
            }

            //default enabled modules personalized by business_type
            $selectedBusinessType = $request->input('business_type', 'retail');
            $business_details['business_type'] = $selectedBusinessType;

            $enabledModules = ['purchases', 'add_sale', 'pos_sale', 'stock_transfers', 'stock_adjustment', 'expenses'];
            if (in_array($selectedBusinessType, ['salon', 'clinic'], true)) {
                $enabledModules[] = 'booking';
                $enabledModules[] = 'service_staff';
            } elseif ($selectedBusinessType === 'restaurant') {
                $enabledModules[] = 'tables';
                $enabledModules[] = 'service_staff';
                $enabledModules[] = 'kitchen';
            }
            $business_details['enabled_modules'] = array_values(array_unique($enabledModules));

            $business = $this->businessUtil->createNewBusiness($business_details);

            //Update user with business id
            $user->business_id = $business->id;
            $user->save();

            $this->businessUtil->newBusinessDefaultResources($business->id, $user->id);
            $new_location = $this->businessUtil->addLocation($business->id, $business_location);

            //create new permission with the new location
            Permission::create(['name' => 'location.'.$new_location->id]);

            DB::commit();

            //Module function to be called after after business is created
            if (config('app.env') != 'demo') {
                $this->moduleUtil->getModuleData('after_business_created', ['business' => $business]);
            }

            // Notify License Administrator / Platform Owner & send Welcome Email to the Merchant
            $package_id = $request->get('package_id', null);
            $this->notifyAdminOfNewMerchant($business, $user, $package_id);
            $this->sendWelcomeEmailToMerchant($business, $user, $package_id);

            // Always require the merchant to sign in with their credentials (never auto-login)
            $output = [
                'success' => 1,
                'msg' => __('business.business_created_succesfully') . ' Please check your email for your welcome details and sign in with your credentials.',
            ];

            return redirect()->route('login')->with('status', $output);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];

            return back()->with('status', $output)->withInput();
        }
    }

    /**
     * Handles the validation username
     *
     * @return \Illuminate\Http\Response
     */
    public function postCheckUsername(Request $request)
    {
        $username = $request->input('username');

        if (! empty($request->input('username_ext'))) {
            $username .= $request->input('username_ext');
        }

        $count = User::where('username', $username)->count();

        if ($count == 0) {
            echo 'true';
            exit;
        } else {
            echo 'false';
            exit;
        }
    }

    /**
     * Shows business settings form
     *
     * @return \Illuminate\Http\Response
     */
    public function getBusinessSettings()
    {
        if (! auth()->user()->can('business_settings.access')) {
            abort(403, 'Unauthorized action.');
        }

        $timezones = DateTimeZone::listIdentifiers(DateTimeZone::ALL);
        $timezone_list = [];
        foreach ($timezones as $timezone) {
            $timezone_list[$timezone] = $timezone;
        }

        $business_id = request()->session()->get('user.business_id');
        $business = Business::where('id', $business_id)->first();

        $currencies = $this->businessUtil->allCurrencies();
        $tax_details = TaxRate::forBusinessDropdown($business_id);
        $tax_rates = $tax_details['tax_rates'];

        $months = [];
        for ($i = 1; $i <= 12; $i++) {
            $months[$i] = __('business.months.'.$i);
        }

        $accounting_methods = [
            'fifo' => __('business.fifo'),
            'lifo' => __('business.lifo'),
        ];
        $commission_agent_dropdown = [
            '' => __('lang_v1.disable'),
            'logged_in_user' => __('lang_v1.logged_in_user'),
            'user' => __('lang_v1.select_from_users_list'),
            'cmsn_agnt' => __('lang_v1.select_from_commisssion_agents_list'),
        ];

        $units_dropdown = Unit::forDropdown($business_id, true);

        $date_formats = Business::date_formats();

        $shortcuts = json_decode($business->keyboard_shortcuts, true);

        $pos_settings = empty($business->pos_settings) ? $this->businessUtil->defaultPosSettings() : json_decode($business->pos_settings, true);

        $email_settings = empty($business->email_settings) ? $this->businessUtil->defaultEmailSettings() : $business->email_settings;

        $sms_settings = empty($business->sms_settings) ? $this->businessUtil->defaultSmsSettings() : $business->sms_settings;

        $modules = $this->moduleUtil->availableModules();

        $theme_colors = $this->theme_colors;

        $mail_drivers = $this->mailDrivers;

        $allow_superadmin_email_settings = System::getProperty('allow_email_settings_to_businesses');

        $custom_labels = ! empty($business->custom_labels) ? json_decode($business->custom_labels, true) : [];

        $common_settings = ! empty($business->common_settings) ? $business->common_settings : [];

        $weighing_scale_setting = ! empty($business->weighing_scale_setting) ? $business->weighing_scale_setting : [];

        $payment_types = $this->moduleUtil->payment_types(null, false, $business_id);

        return view('business.settings', compact('business', 'currencies', 'tax_rates', 'timezone_list', 'months', 'accounting_methods', 'commission_agent_dropdown', 'units_dropdown', 'date_formats', 'shortcuts', 'pos_settings', 'modules', 'theme_colors', 'email_settings', 'sms_settings', 'mail_drivers', 'allow_superadmin_email_settings', 'custom_labels', 'common_settings', 'weighing_scale_setting', 'payment_types'));
    }

    /**
     * Updates business settings
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function postBusinessSettings(Request $request)
    {
        if (! auth()->user()->can('business_settings.access')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $notAllowed = $this->businessUtil->notAllowedInDemo();
            if (! empty($notAllowed)) {
                return $notAllowed;
            }            // Fetch business early so business_type logic can access existing data
            $business_id = request()->session()->get('user.business_id');
            $business = Business::where('id', $business_id)->first();

            $business_details = $request->only(['name', 'start_date', 'currency_id', 'tax_label_1', 'tax_number_1', 'tax_label_2', 'tax_number_2', 'default_profit_percent', 'default_sales_tax', 'default_sales_discount', 'sell_price_tax', 'sku_prefix', 'time_zone', 'fy_start_month', 'accounting_method', 'transaction_edit_days', 'sales_cmsn_agnt', 'item_addition_method', 'currency_symbol_placement', 'on_product_expiry',
                'stop_selling_before', 'default_unit', 'expiry_type', 'date_format',
                'time_format', 'ref_no_prefixes', 'theme_color', 'email_settings',
                'sms_settings', 'rp_name', 'amount_for_unit_rp',
                'min_order_total_for_rp', 'max_rp_per_order', 'redeem_amount_per_unit_rp',
                'min_order_total_for_redeem', 'min_redeem_point', 'max_redeem_point', 'rp_expiry_period',
                'rp_expiry_type', 'custom_labels', 'weighing_scale_setting',
                'code_label_1', 'code_1', 'code_label_2', 'code_2', 'currency_precision', 'quantity_precision', 'business_type',
                'kuwait_cr_number', 'kuwait_moci_license', 'kuwait_paci_number', ]); 

            $business_details['enable_xbrl_reporting'] = !empty($request->input('enable_xbrl_reporting')) ? 1 : 0;
            $business_details['enable_kuwait_vat_ready'] = !empty($request->input('enable_kuwait_vat_ready')) ? 1 : 0; 

            // Auto-enable modules based on business type
            $businessType = $request->input('business_type');
            
            // Set business type config if type is present
            if ($businessType) {
                $business_details['business_type'] = $businessType;
                $business_details['business_type_config'] = json_encode([
                    'type' => $businessType,
                    'configured_at' => now()->toISOString(),
                ]);
            }
            
            // Map business types to their required module keys
            // 'booking' and 'kitchen' are standard enabled_modules keys
            // 'repair' and 'wholesale' are custom business-type flags
            $typeModules = [
                'saloon' => ['booking'],
                'repair' => ['repair'],
                'restaurant' => ['kitchen'],
                'retail' => [],
                'wholesale' => ['wholesale'],
                'clinic' => ['booking'],
                'other' => [],
            ];
            
            // Store type modules to merge AFTER form checkbox processing
            $businessTypeModules = !empty($businessType) && isset($typeModules[$businessType])
                ? $typeModules[$businessType]
                : [];

            if (! empty($request->input('enable_rp')) && $request->input('enable_rp') == 1) {
                $business_details['enable_rp'] = 1;
            } else {
                $business_details['enable_rp'] = 0;
            }

            $business_details['amount_for_unit_rp'] = ! empty($business_details['amount_for_unit_rp']) ? $this->businessUtil->num_uf($business_details['amount_for_unit_rp']) : 1;
            $business_details['min_order_total_for_rp'] = ! empty($business_details['min_order_total_for_rp']) ? $this->businessUtil->num_uf($business_details['min_order_total_for_rp']) : 1;
            $business_details['redeem_amount_per_unit_rp'] = ! empty($business_details['redeem_amount_per_unit_rp']) ? $this->businessUtil->num_uf($business_details['redeem_amount_per_unit_rp']) : 1;
            $business_details['min_order_total_for_redeem'] = ! empty($business_details['min_order_total_for_redeem']) ? $this->businessUtil->num_uf($business_details['min_order_total_for_redeem']) : 1;

            $business_details['default_profit_percent'] = ! empty($business_details['default_profit_percent']) ? $this->businessUtil->num_uf($business_details['default_profit_percent']) : 0;

            $business_details['default_sales_discount'] = ! empty($business_details['default_sales_discount']) ? $this->businessUtil->num_uf($business_details['default_sales_discount']) : 0;

            if (! empty($business_details['start_date'])) {
                $business_details['start_date'] = $this->businessUtil->uf_date($business_details['start_date']);
            }

            if (! empty($request->input('enable_tooltip')) && $request->input('enable_tooltip') == 1) {
                $business_details['enable_tooltip'] = 1;
            } else {
                $business_details['enable_tooltip'] = 0;
            }

            $business_details['enable_product_expiry'] = ! empty($request->input('enable_product_expiry')) && $request->input('enable_product_expiry') == 1 ? 1 : 0;
            if ($business_details['on_product_expiry'] == 'keep_selling') {
                $business_details['stop_selling_before'] = null;
            }

            $business_details['stock_expiry_alert_days'] = ! empty($request->input('stock_expiry_alert_days')) ? $request->input('stock_expiry_alert_days') : 30;

            //Check for Purchase currency
            if (! empty($request->input('purchase_in_diff_currency')) && $request->input('purchase_in_diff_currency') == 1) {
                $business_details['purchase_in_diff_currency'] = 1;
                $business_details['purchase_currency_id'] = $request->input('purchase_currency_id');
                $business_details['p_exchange_rate'] = $request->input('p_exchange_rate');
            } else {
                $business_details['purchase_in_diff_currency'] = 0;
                $business_details['purchase_currency_id'] = null;
                $business_details['p_exchange_rate'] = 1;
            }

            //upload logo
            $logo_name = $this->businessUtil->uploadFile($request, 'business_logo', 'business_logos', 'image');
            if (! empty($logo_name)) {
                $business_details['logo'] = $logo_name;
            }

            $checkboxes = ['enable_editing_product_from_purchase',
                'enable_inline_tax',
                'enable_brand', 'enable_category', 'enable_sub_category', 'enable_price_tax', 'enable_purchase_status',
                'enable_lot_number', 'enable_racks', 'enable_row', 'enable_position', 'enable_sub_units', ];
            foreach ($checkboxes as $value) {
                $business_details[$value] = ! empty($request->input($value)) && $request->input($value) == 1 ? 1 : 0;
            }

            //Update business settings
            if (! empty($business_details['logo'])) {
                $business->logo = $business_details['logo'];
            } else {
                unset($business_details['logo']);
            }

            //System settings
            $shortcuts = $request->input('shortcuts');
            $business_details['keyboard_shortcuts'] = json_encode($shortcuts);

           // Get existing pos_settings
            $pos_settings = $request->input('pos_settings', []);

            $pre_busines_detail = $this->businessUtil->getDetails($business_id);
            $pre_pos_setting = json_decode($pre_busines_detail->pos_settings, true) ?? [];
            for ($i = 1; $i <= 10; $i++) {
                $inputName = "carousel_image_$i"; // Image field names should be like carousel_image_1, carousel_image_2, etc.

                if ($request->hasFile($inputName)) {
                    $image_name = $this->businessUtil->uploadFile($request, $inputName, 'carousel_images', 'image');
                    $pos_settings[$inputName] = $image_name; // Store image URL inside pos_settings
                }else if (isset($pre_pos_setting[$inputName])){
                    $pos_settings[$inputName] = $pre_pos_setting[$inputName] ?? null;
                }
            }
            $default_pos_settings = $this->businessUtil->defaultPosSettings();
            foreach ($default_pos_settings as $key => $value) {
                if (! isset($pos_settings[$key])) {
                    $pos_settings[$key] = $value;
                }
            }
            // Save pos_settings as JSON
            $business_details['pos_settings'] = json_encode($pos_settings);

            $business_details['custom_labels'] = json_encode($business_details['custom_labels']);

            $business_details['common_settings'] = ! empty($request->input('common_settings')) ? $request->input('common_settings') : [];

            //Enabled modules - merge form checkboxes with business type required modules
            $enabled_modules = $request->input('enabled_modules');
            if (is_null($enabled_modules)) {
                $enabled_modules = [];
            }
            // Ensure business type required modules are always included
            if (! empty($businessTypeModules)) {
                $enabled_modules = array_unique(array_merge($enabled_modules, $businessTypeModules));
            }
            $business_details['enabled_modules'] = ! empty($enabled_modules) ? $enabled_modules : null;
            $business->fill($business_details);
            $business->save();

            //update session data
            $request->session()->put('business', $business);

            //Update Currency details
            $currency = Currency::find($business->currency_id);
            $request->session()->put('currency', [
                'id' => $currency->id,
                'code' => $currency->code,
                'symbol' => $currency->symbol,
                'thousand_separator' => $currency->thousand_separator,
                'decimal_separator' => $currency->decimal_separator,
            ]);

            //update current financial year to session
            $financial_year = $this->businessUtil->getCurrentFinancialYear($business->id);
            $request->session()->put('financial_year', $financial_year);

            $output = ['success' => 1,
                'msg' => __('business.settings_updated_success'),
            ];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return redirect('business/settings')->with('status', $output);
    }

    /**
     * Handles the validation email
     *
     * @return \Illuminate\Http\Response
     */
    public function postCheckEmail(Request $request)
    {
        if(config('constants.do_not_allow_disposable_email') && $request->input('is_disposable_email')) {

            $email_validator = Validator::make($request->only('email'), [
                'email' => 'email|indisposable',
            ], [
                'email.indisposable' => __('validation.indisposable'),
            ]);

            if ($email_validator->fails()) {
                echo $email_validator->errors()->first('email');
                exit;
            }
        }

        // Second: uniqueness check (existing behavior)
        $query = User::where('email', $request->input('email'));

        if (! empty($request->input('user_id'))) {
            $user_id = $request->input('user_id');
            $query->where('id', '!=', $user_id);
        }

        $exists = $query->exists();
        if (! $exists) {
            echo 'true';
            exit;
        } else {
            // If indisposable mode, return message string; else preserve boolean 'false' for legacy consumers.
            if ($request->boolean('is_disposable_email')) {
                echo __('validation.unique', ['attribute' => __('business.email')]);
            } else {
                echo 'false';
            }
            exit;
        }
    }

    public function getEcomSettings()
    {
        try {
            $api_token = request()->header('API-TOKEN');
            $api_settings = $this->moduleUtil->getApiSettings($api_token);

            $settings = Business::where('id', $api_settings->business_id)
                        ->value('ecom_settings');

            $settings_array = ! empty($settings) ? json_decode($settings, true) : [];

            if (! empty($settings_array['slides'])) {
                foreach ($settings_array['slides'] as $key => $value) {
                    $settings_array['slides'][$key]['image_url'] = ! empty($value['image']) ? url('uploads/img/'.$api_settings->business_id.'/'.$value['image']) : '';
                }
            }
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return $this->respondWentWrong($e);
        }

        return $this->respond($settings_array);
    }

    /**
     * Handles the testing of email configuration
     *
     * @return \Illuminate\Http\Response
     */
    public function testEmailConfiguration(Request $request)
    {
        try {
            $email_settings = $request->input();

            $data['email_settings'] = $email_settings;
            \Notification::route('mail', $email_settings['mail_from_address'])
            ->notify(new TestEmailNotification($data));

            $output = [
                'success' => 1,
                'msg' => __('lang_v1.email_tested_successfully'),
            ];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = [
                'success' => 0,
                'msg' => $e->getMessage(),
            ];
        }

        return $output;
    }

    /**
     * Handles the testing of sms configuration
     *
     * @return \Illuminate\Http\Response
     */
    public function testSmsConfiguration(Request $request)
    {
        try {
            $sms_settings = $request->input();

            $data = [
                'sms_settings' => $sms_settings,
                'mobile_number' => $sms_settings['test_number'],
                'sms_body' => 'This is a test SMS',
            ];
            if (! empty($sms_settings['test_number'])) {
                $response = $this->businessUtil->sendSms($data);
                $parameter_type = isset($sms_settings['data_parameter_type']) ? $sms_settings['data_parameter_type'] : 'form-data';

                if($parameter_type == 'json'){

                    $body = json_decode($response->getBody(), true);
                    // Optional: Check if 'status' or 'success' is true inside JSON (based on API format)
                    return ['success' => true, 'msg' => 'SMS sent successfully', 'data' => $body];
                }
            } else {
                $response = __('lang_v1.test_number_is_required');
            }

            $output = [
                'success' => 1,
                'msg' => $response,
            ];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = [
                'success' => 0,
                'msg' => $e->getMessage(),
            ];
        }

        return $output;
    }
}
