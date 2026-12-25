@if(empty($is_admin))
    <h3>@lang('business.business')</h3>
@endif
{!! Form::hidden('language', request()->lang); !!}

<fieldset>
<legend class="text-black">@lang('business.business_details'):</legend>

{{-- Hidden honeypot field to trap automated registration bots --}}
<div style="position:absolute;left:-9999px;top:-9999px;" aria-hidden="true">
    <label for="company_fax_url">Company Fax URL</label>
    <input type="text" name="company_fax_url" id="company_fax_url" value="" tabindex="-1" autocomplete="off">
</div>

@if(!empty($is_register) && !empty($packages) && $packages->isNotEmpty())
<div class="col-md-12" style="margin-bottom: 16px;">
    <div class="form-group">
        <label style="font-weight: 600; margin-bottom: 8px; display: block;">
            <i class="fa fa-tags text-primary"></i> Choose Your Plan:*
        </label>
        <div class="row">
            @foreach($packages as $idx => $pkg)
                @php
                    $isFree = ((float) ($pkg->price ?? 0)) <= 0;
                    $isChecked = (!empty($package_id) && (int) $package_id === (int) $pkg->id) || (empty($package_id) && ($isFree || $idx === 0));
                @endphp
                <div class="col-sm-4" style="margin-bottom: 10px;">
                    <label style="display:block; border:1px solid #d1d5db; border-radius:10px; padding:12px; cursor:pointer; background:#f8fafc;">
                        <input type="radio" name="package_id" value="{{ $pkg->id }}" {{ $isChecked ? 'checked' : '' }} required style="margin-right:6px;">
                        <strong>{{ $pkg->name }}</strong>
                        <div style="margin-top:6px; font-size:13px; color:#0f766e; font-weight:600;">
                            @if($isFree)
                                Free Plan
                            @else
                                {{ number_format((float) $pkg->price, 2) }} / {{ $pkg->interval ?? 'month' }}
                            @endif
                        </div>
                        @if(!empty($pkg->trial_days))
                            <div style="font-size:11px; color:#64748b;">{{ $pkg->trial_days }} days free trial</div>
                        @endif
                    </label>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endif

@if(!empty($is_register))
<div class="col-md-12" style="margin-bottom: 10px;">
    <div class="form-group">
        <label for="business_type" style="font-weight: 600;">
            What type of business are you dealing in?:*
            <a href="javascript:void(0);" data-toggle="modal" data-target="#why_business_type_modal" style="margin-left:8px; font-size:12px; font-weight:500; color:#0284c7;">
                <i class="fa fa-question-circle"></i> Why do we ask this?
            </a>
        </label>
        <div class="input-group">
            <span class="input-group-addon"><i class="fa fa-store"></i></span>
            <select name="business_type" id="business_type" class="form-control" required>
                @foreach(($business_types ?? ['retail' => 'Retail / General Store', 'salon' => 'Salon & Spa', 'clinic' => 'Clinic / Medical', 'repair' => 'Repair Shop', 'restaurant' => 'Restaurant / Cafe', 'wholesale' => 'Wholesale']) as $bKey => $bLabel)
                    <option value="{{ $bKey }}" {{ old('business_type', 'retail') === $bKey ? 'selected' : '' }}>{{ $bLabel }}</option>
                @endforeach
            </select>
        </div>
    </div>
</div>

{{-- Modal explaining why we ask for business type --}}
<div class="modal fade" id="why_business_type_modal" tabindex="-1" role="dialog" aria-labelledby="whyBusinessTypeLabel">
    <div class="modal-dialog" role="document">
        <div class="modal-content" style="border-radius: 12px;">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="whyBusinessTypeLabel">
                    <i class="fa fa-magic text-primary"></i> Why We Ask About Your Business Type
                </h4>
            </div>
            <div class="modal-body" style="font-size: 14px; line-height: 1.6; color: #334155;">
                <p>We use your business type to <strong>personalize your Vendify POS experience automatically</strong> from day one:</p>
                <ul style="padding-left: 18px;">
                    <li><strong>Retail & Wholesale:</strong> Fast barcode checkout, inventory transfers, bulk price tiers, and thermal receipts.</li>
                    <li><strong>Salon & Clinic:</strong> Live Appointments Calendar, staff scheduling, and service-based billing.</li>
                    <li><strong>Repair Shop:</strong> Active Repair Tickets, device tracking, parts + labor billing.</li>
                    <li><strong>Restaurant & Cafe:</strong> Table management, Dine-in / Takeaway / Delivery, and Kitchen Order Tickets (KOT).</li>
                </ul>
                <p style="margin-bottom:0; color:#64748b; font-size:12px;">You can also customize your POS layout anytime later using the built-in Canvas Designer.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" data-dismiss="modal">Got it</button>
            </div>
        </div>
    </div>
</div>
@endif

<div class="col-md-12">
    <div class="form-group">
        {!! Form::label('name', __('business.business_name') . ':*' ) !!}
        <div class="input-group">
            <span class="input-group-addon">
                <i class="fa fa-suitcase"></i>
            </span>
            {!! Form::text('name', null, ['class' => 'form-control','placeholder' => __('business.business_name'), 'required']); !!}
        </div>
    </div>
</div>
        
<div class="col-md-6">
    <div class="form-group">
    {!! Form::label('start_date', __('business.start_date') . ':') !!}
    <div class="input-group">
        <span class="input-group-addon">
            <i class="fa fa-calendar"></i>
        </span>
        {!! Form::text('start_date', null, ['class' => 'form-control start-date-picker','placeholder' => __('business.start_date'), 'readonly']); !!}
    </div>
    </div>
</div>
<div class="col-md-6">
    <div class="form-group">
    {!! Form::label('currency_id', __('business.currency') . ':*') !!}
    <div class="input-group">
        <span class="input-group-addon">
            <i class="fas fa-money-bill-alt"></i>
        </span>
        {!! Form::select('currency_id', $currencies, '', ['class' => 'form-control select2_register','placeholder' => __('business.currency_placeholder'), 'required']); !!}
    </div>
    </div>
</div>
<div class="clearfix"></div>
<div class="col-md-6">
    <div class="form-group">
        {!! Form::label('business_logo', __('business.upload_logo') . ':') !!}
        {!! Form::file('business_logo', ['accept' => 'image/*']); !!}
    </div>
</div>
<div class="col-md-6">
    <div class="form-group">
        {!! Form::label('website', __('lang_v1.website') . ':') !!}
        <div class="input-group">
            <span class="input-group-addon">
                <i class="fa fa-globe"></i>
            </span>
            {!! Form::text('website', null, ['class' => 'form-control','placeholder' => __('lang_v1.website')]); !!}
        </div>
    </div>
</div>
<div class="clearfix"></div>
<div class="col-md-6">
    <div class="form-group">
    {!! Form::label('mobile', __('lang_v1.business_telephone') . ':') !!}
    <div class="input-group">
        <span class="input-group-addon">
            <i class="fa fa-phone"></i>
        </span>
        {!! Form::text('mobile', null, ['class' => 'form-control','placeholder' => __('lang_v1.business_telephone')]); !!}
    </div>
    </div>
</div>

<div class="col-md-6">
    <div class="form-group">
        {!! Form::label('alternate_number', __('business.alternate_number') . ':') !!}
        <div class="input-group">
            <span class="input-group-addon">
                <i class="fa fa-phone"></i>
            </span>
            {!! Form::text('alternate_number', null, ['class' => 'form-control','placeholder' => __('business.alternate_number')]); !!}
        </div>
    </div>
</div>

<div class="clearfix"></div>

<div class="col-md-6">
    <div class="form-group">
    {!! Form::label('country', __('business.country') . ':*') !!}
    <div class="input-group">
        <span class="input-group-addon">
            <i class="fa fa-globe"></i>
        </span>
        <select name="country" id="country" class="form-control select2_geo"
            data-geo-url="{{ asset('js/geo_locations.json?v=1') }}"
            data-placeholder="{{ __('business.country') }}"
            data-selected="{{ old('country', '') }}"
            required>
            <option value="">{{ __('business.country') }}</option>
        </select>
    </div>
    </div>
</div>

<div class="col-md-6">
    <div class="form-group">
    {!! Form::label('state',__('business.state') . ':*') !!}
    <div class="input-group">
        <span class="input-group-addon">
            <i class="fa fa-map-marker"></i>
        </span>
        <select name="state" id="state" class="form-control select2_geo"
            data-placeholder="{{ __('business.state') }}"
            data-selected="{{ old('state', '') }}"
            required>
            <option value="">{{ __('business.state') }}</option>
        </select>
    </div>
    </div>
</div>
<div class="clearfix"></div>
<div class="col-md-6">
    <div class="form-group">
    {!! Form::label('city',__('business.city'). ':*') !!}
    <div class="input-group">
        <span class="input-group-addon">
            <i class="fa fa-map-marker"></i>
        </span>
        <select name="city" id="city" class="form-control select2_geo"
            data-placeholder="{{ __('business.city') }}"
            data-selected="{{ old('city', '') }}"
            required>
            <option value="">{{ __('business.city') }}</option>
        </select>
    </div>
    </div>
</div>
<div class="col-md-6">
    <div class="form-group">
    {!! Form::label('zip_code', __('business.zip_code') . ':*') !!}
    <div class="input-group">
        <span class="input-group-addon">
            <i class="fa fa-map-marker"></i>
        </span>
        {!! Form::text('zip_code', null, ['class' => 'form-control','placeholder' => __('business.zip_code_placeholder'), 'required']); !!}
    </div>
    </div>
</div>
<div class="clearfix"></div>
<div class="col-md-6">
    <div class="form-group">
    {!! Form::label('landmark', __('business.landmark') . ':*') !!}
    <div class="input-group">
        <span class="input-group-addon">
            <i class="fa fa-map-marker"></i>
        </span>
        {!! Form::text('landmark', null, ['class' => 'form-control','placeholder' => __('business.landmark'), 'required']); !!}
    </div>
    </div>
</div>
<div class="col-md-6">
    <div class="form-group">
        {!! Form::label('time_zone', __('business.time_zone') . ':*') !!}
        <div class="input-group">
            <span class="input-group-addon">
                <i class="fas fa-clock"></i>
            </span>
            {!! Form::select('time_zone', $timezone_list, config('app.timezone'), ['class' => 'form-control select2_register','placeholder' => __('business.time_zone'), 'required']); !!}
        </div>
    </div>
</div>
</fieldset>

<!-- tax details -->
@if(empty($is_admin))
    <h3>@lang('business.business_settings')</h3>

    <fieldset>
    <legend class="text-black">@lang('business.business_settings'):</legend>
    <div class="col-md-6">
        <div class="form-group">
            {!! Form::label('tax_label_1', __('business.tax_1_name') . ':') !!}
            <div class="input-group">
                <span class="input-group-addon">
                    <i class="fa fa-info"></i>
                </span>
                {!! Form::text('tax_label_1', null, ['class' => 'form-control','placeholder' => __('business.tax_1_placeholder')]); !!}
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <div class="form-group">
            {!! Form::label('tax_number_1', __('business.tax_1_no') . ':') !!}
            <div class="input-group">
                <span class="input-group-addon">
                    <i class="fa fa-info"></i>
                </span>
                {!! Form::text('tax_number_1', null, ['class' => 'form-control']); !!}
            </div>
        </div>
    </div>
    <div class="clearfix"></div>
    <div class="col-md-6">
        <div class="form-group">
            {!! Form::label('tax_label_2',__('business.tax_2_name') . ':') !!}
            <div class="input-group">
                <span class="input-group-addon">
                    <i class="fa fa-info"></i>
                </span>
                {!! Form::text('tax_label_2', null, ['class' => 'form-control','placeholder' => __('business.tax_1_placeholder')]); !!}
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <div class="form-group">
            {!! Form::label('tax_number_2',__('business.tax_2_no') . ':') !!}
            <div class="input-group">
                <span class="input-group-addon">
                    <i class="fa fa-info"></i>
                </span>
                {!! Form::text('tax_number_2', null, ['class' => 'form-control',]); !!}
            </div>
        </div>
    </div>
    <div class="clearfix"></div>
    <div class="col-md-6">
        <div class="form-group">
            {!! Form::label('fy_start_month', __('business.fy_start_month') . ':*') !!} @show_tooltip(__('tooltip.fy_start_month'))
            <div class="input-group">
                <span class="input-group-addon">
                    <i class="fa fa-calendar"></i>
                </span>
                {!! Form::select('fy_start_month', $months, null, ['class' => 'form-control select2_register', 'required', 'style' => 'width:100%;']); !!}
            </div>
        </div>
    </div>
    <div class="col-sm-6">
        <div class="form-group">
            {!! Form::label('accounting_method', __('business.accounting_method') . ':*') !!}
            <div class="input-group">
                <span class="input-group-addon">
                    <i class="fa fa-calculator"></i>
                </span>
                {!! Form::select('accounting_method', $accounting_methods, null, ['class' => 'form-control select2_register', 'required', 'style' => 'width:100%;']); !!}
            </div>
        </div>
    </div>
    </fieldset>
@endif

<!-- Owner Information -->
@if(empty($is_admin))
    <h3>@lang('business.owner')</h3>
@endif

<fieldset>
<legend class="text-black">@lang('business.owner_info')</legend>
<div class="col-md-4">
    <div class="form-group">
        {!! Form::label('surname', __('business.prefix') . ':') !!}
        <div class="input-group">
            <span class="input-group-addon">
                <i class="fa fa-info"></i>
            </span>
            {!! Form::text('surname', null, ['class' => 'form-control','placeholder' => __('business.prefix_placeholder')]); !!}
        </div>
    </div>
</div>

<div class="col-md-4">
    <div class="form-group">
        {!! Form::label('first_name', __('business.first_name') . ':*') !!}
        <div class="input-group">
            <span class="input-group-addon">
                <i class="fa fa-info"></i>
            </span>
            {!! Form::text('first_name', null, ['class' => 'form-control','placeholder' => __('business.first_name'), 'required']); !!}
        </div>
    </div>
</div>

<div class="col-md-4">
    <div class="form-group">
        {!! Form::label('last_name', __('business.last_name') . ':') !!}
        <div class="input-group">
            <span class="input-group-addon">
                <i class="fa fa-info"></i>
            </span>
            {!! Form::text('last_name', null, ['class' => 'form-control','placeholder' =>  __('business.last_name')]); !!}
        </div>
    </div>
</div>
<div class="clearfix"></div>
<div class="col-md-6">
    <div class="form-group">
        {!! Form::label('username', __('business.username') . ':*') !!}
        <div class="input-group">
            <span class="input-group-addon">
                <i class="fa fa-user"></i>
            </span>
            {!! Form::text('username', null, ['class' => 'form-control','placeholder' => __('business.username'), 'required']); !!}
        </div>
    </div>
</div>

<div class="col-md-6">
    <div class="form-group">
        {!! Form::label('email', __('business.email') . ':*') !!}
        <div class="input-group">
            <span class="input-group-addon">
                <i class="fa fa-envelope"></i>
            </span>
            {!! Form::text('email', null, ['class' => 'form-control','placeholder' => __('business.email'), 'required']); !!}
        </div>
    </div>
</div>
<div class="clearfix"></div>
<div class="col-md-6">
    <div class="form-group">
        {!! Form::label('password', __('business.password') . ':*') !!}
        <div class="input-group">
            <span class="input-group-addon">
                <i class="fa fa-lock"></i>
            </span>
            {!! Form::password('password', ['class' => 'form-control','placeholder' => __('business.password'), 'required']); !!}
        </div>
    </div>
</div>

<div class="col-md-6">
    <div class="form-group">
        {!! Form::label('confirm_password', __('business.confirm_password') . ':*') !!}
        <div class="input-group">
            <span class="input-group-addon">
                <i class="fa fa-lock"></i>
            </span>
            {!! Form::password('confirm_password', ['class' => 'form-control','placeholder' => __('business.confirm_password'), 'required']); !!}
        </div>
    </div>
</div>
<div class="clearfix"></div>
    @if(!empty($system_settings['superadmin_enable_register_tc']) && !empty($is_register))
        <div class="col-md-6">
            <div>
                <label>
                    {!! Form::checkbox('accept_tc', 0, false, ['required', 'class' => 'input-check-box']); !!}
                    <a class="terms_condition cursor-pointer" data-toggle="modal" data-target="#tc_modal">
                        @lang('lang_v1.accept_terms_and_conditions') <i></i>
                    </a>
                </label>
            </div>
            @include('business.partials.terms_conditions')
        </div>
    @endif

    @if(!empty($is_register) && isset($captchaA, $captchaB))
        <div class="col-md-6">
            <div class="form-group">
                <label for="human_verification_answer">
                    <i class="fa fa-shield-alt text-success"></i> Human Verification:* What is <strong>{{ $captchaA }} + {{ $captchaB }}</strong>?
                </label>
                <input type="number" name="human_verification_answer" id="human_verification_answer" class="form-control" placeholder="Enter sum" required>
                @if ($errors->has('human_verification_answer'))
                    <span class="text-danger">{{ $errors->first('human_verification_answer') }}</span>
                @endif
                @if ($errors->has('bot_check'))
                    <span class="text-danger">{{ $errors->first('bot_check') }}</span>
                @endif
            </div>
        </div>
    @endif

    @if(!empty($is_register))
        <div class="col-md-12" style="margin-top: 8px;">
            <div class="form-group" style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 14px;">
                <label style="font-weight: 500; margin-bottom: 0; cursor: pointer; display: flex; align-items: flex-start; gap: 8px;">
                    <input type="checkbox" name="accept_policies" id="accept_policies" value="1" {{ old('accept_policies') ? 'checked' : '' }} required style="margin-top: 3px;">
                    <span>
                        I have read and agree to the
                        <a href="{{ route('legal.terms') }}" target="_blank" rel="noopener" style="color: #0284c7; font-weight: 600;">Terms &amp; Conditions</a>,
                        <a href="{{ route('legal.privacy') }}" target="_blank" rel="noopener" style="color: #0284c7; font-weight: 600;">Privacy Policy</a>, and
                        <a href="{{ route('legal.program') }}" target="_blank" rel="noopener" style="color: #0284c7; font-weight: 600;">Program Policy</a>.*
                    </span>
                </label>
                @if ($errors->has('accept_policies'))
                    <div class="text-danger" style="margin-top: 6px;">{{ $errors->first('accept_policies') }}</div>
                @endif
            </div>
        </div>
    @endif

    @if(config('constants.enable_recaptcha') && filled(config('constants.google_recaptcha_key')) && filled(config('constants.google_recaptcha_secret')) && !empty($is_register))
        <div class="col-md-6">
            <div class="form-group">
                <div id="recaptcha-container"></div>
                @if ($errors->has('g-recaptcha-response'))
                    <span class="text-danger">{{ $errors->first('g-recaptcha-response') }}</span>
                @endif
            </div>
        </div>
    @endif
<div class="clearfix"></div>
</fieldset>
@if(config('constants.enable_recaptcha') && filled(config('constants.google_recaptcha_key')) && filled(config('constants.google_recaptcha_secret')) && !empty($is_register))
    <script>
        window.RECAPTCHA_SITE_KEY = "{{ config('constants.google_recaptcha_key') }}";
    </script>
@endif
