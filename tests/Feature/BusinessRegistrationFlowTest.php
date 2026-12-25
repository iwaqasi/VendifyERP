<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessRegistrationFlowTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function registration_page_renders_business_type_why_popup_and_human_verification(): void
    {
        config(['constants.allow_registration' => true]);

        $response = $this->get('/business/register');
        $response->assertStatus(200);
        $response->assertSee('What type of business are you dealing in?', false);
        $response->assertSee('Why do we ask this?', false);
        $response->assertSee('Why We Ask About Your Business Type', false);
        $response->assertSee('Human Verification:', false);
        $response->assertSee('company_fax_url', false);
        $response->assertSee('accept_policies', false);
        $response->assertSee('/legal/terms', false);
        $response->assertSee('/legal/privacy', false);
        $response->assertSee('/legal/program-policy', false);
    }

    /** @test */
    public function legal_policy_pages_are_publicly_accessible(): void
    {
        $this->get('/legal/terms')->assertStatus(200)->assertSee('Terms &amp; Conditions', false);
        $this->get('/legal/privacy')->assertStatus(200)->assertSee('Privacy Policy', false);
        $this->get('/legal/program-policy')->assertStatus(200)->assertSee('Program Policy', false);
    }

    /** @test */
    public function registration_requires_accepting_legal_policies(): void
    {
        config(['constants.allow_registration' => true]);

        $response = $this->withSession([
            'register_captcha_sum' => 8,
            'register_form_loaded_at' => now()->subSeconds(10)->timestamp,
        ])->post('/business/register', [
            'name' => 'No Policy Shop',
            'business_type' => 'retail',
            'currency_id' => 1,
            'country' => 'Kuwait',
            'state' => 'Hawalli',
            'city' => 'Salmiya',
            'zip_code' => '22001',
            'landmark' => 'Block 1',
            'time_zone' => 'Asia/Kuwait',
            'first_name' => 'Test',
            'username' => 'nopolicyuser',
            'email' => 'nopolicy@example.com',
            'password' => 'Secret123!',
            'fy_start_month' => 1,
            'accounting_method' => 'fifo',
            'human_verification_answer' => '8',
        ]);

        $response->assertSessionHasErrors('accept_policies');
    }

    /** @test */
    public function honeypot_blocks_automated_bot_registration(): void
    {
        config(['constants.allow_registration' => true]);

        $response = $this->withSession([
            'register_captcha_sum' => 7,
            'register_form_loaded_at' => now()->subSeconds(10)->timestamp,
        ])->post('/business/register', [
            'name' => 'Bot Spam Shop',
            'business_type' => 'retail',
            'company_fax_url' => 'http://spam.bot/evil',
            'human_verification_answer' => '7',
        ]);

        $response->assertSessionHasErrors('bot_check');
    }

    /** @test */
    public function incorrect_human_verification_answer_blocks_registration(): void
    {
        config(['constants.allow_registration' => true]);

        $response = $this->withSession([
            'register_captcha_sum' => 11,
            'register_form_loaded_at' => now()->subSeconds(10)->timestamp,
        ])->post('/business/register', [
            'name' => 'Wrong Captcha Shop',
            'business_type' => 'salon',
            'company_fax_url' => '',
            'human_verification_answer' => '99',
        ]);

        $response->assertSessionHasErrors('human_verification_answer');
    }
}
