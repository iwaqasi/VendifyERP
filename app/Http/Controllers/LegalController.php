<?php

namespace App\Http\Controllers;

class LegalController extends Controller
{
    public function terms()
    {
        $contentHtml = <<<'HTML'
<h2>1. Acceptance of Terms</h2>
<p>By creating a merchant account or accessing VendifyERP and Vendify POS ("the Platform"), operated by Arksoft Solutions, you agree to be bound by these Terms &amp; Conditions, our Privacy Policy, and our Program Policy. If you are registering on behalf of a business entity, you represent that you have authority to bind that organization.</p>

<h2>2. Account Registration &amp; Tenant Isolation</h2>
<ul>
    <li>You must provide accurate business, contact, and tax registration information and keep your credentials confidential.</li>
    <li>Each merchant workspace is assigned a unique <strong>POS Tenant ID (UUID)</strong> and logical multi-tenant isolation. You are solely responsible for all staff accounts, PIN codes, and POS devices authorized under your Tenant ID.</li>
    <li>New accounts may be subject to review or activation by the Platform Administrator to prevent abuse or fraudulent signups.</li>
</ul>

<h2>3. Subscriptions, Free Plans &amp; Billing</h2>
<ul>
    <li>Paid plans are billed according to the billing interval selected (Monthly or Annual) and include any stated free trial period.</li>
    <li>Free plans are provided for legitimate evaluation and small-business usage subject to plan limits (locations, users, products, and monthly invoices).</li>
    <li>Arksoft Solutions reserves the right to suspend or terminate accounts that exceed plan limits, violate these terms, or remain unpaid past the grace period.</li>
</ul>

<h2>4. Merchant Data &amp; Financial Responsibility</h2>
<p>You retain ownership of all product catalogs, customer records, invoices, and accounting data entered into the Platform. You are responsible for verifying tax rates, invoice numbering, and local statutory compliance (including GCC VAT and Kuwait MOCI reporting requirements) with your qualified accountant or tax advisor.</p>

<h2>5. Availability, Support &amp; Limitation of Liability</h2>
<p>We strive for high availability and maintain regular backups, but the Platform is provided "as is" without warranties of uninterrupted or error-free operation. To the maximum extent permitted by law, Arksoft Solutions shall not be liable for indirect, incidental, or consequential damages, or loss of profits exceeding the subscription fees paid by you in the preceding three (3) months.</p>

<h2>6. Contact</h2>
<p>For legal inquiries or support, contact <a href="mailto:support@arksoftsolutions.com">support@arksoftsolutions.com</a>.</p>
HTML;

        return view('legal.policy', [
            'title' => 'Terms & Conditions',
            'active' => 'terms',
            'contentHtml' => $contentHtml,
        ]);
    }

    public function privacy()
    {
        $contentHtml = <<<'HTML'
<h2>1. Information We Collect</h2>
<ul>
    <li><strong>Account &amp; Business Data:</strong> Business name, industry type, address, timezone, currency, tax identifiers, owner name, email, phone number, and hashed passwords.</li>
    <li><strong>Operational &amp; POS Data:</strong> Products, inventory, sales invoices, payment methods, staff attendance records, and customer profiles that you choose to store in your workspace.</li>
    <li><strong>Security &amp; Technical Logs:</strong> IP addresses, login attempts, device identifiers, and audit trails used to protect your tenant against unauthorized access and automated abuse.</li>
</ul>

<h2>2. How We Use Your Information</h2>
<ul>
    <li>To provision, host, and personalize your ERP and Vendify POS workspace according to your selected business type.</li>
    <li>To deliver transactional emails (account welcome, activation alerts, password resets, and billing notices).</li>
    <li>To maintain platform security, prevent fraud/bot signups, and diagnose technical issues.</li>
</ul>

<h2>3. Data Isolation, Storage &amp; Security</h2>
<p>Your business data is stored in our secured PostgreSQL infrastructure with tenant-scoped access controls, encrypted transport (HTTPS/TLS), and hashed credentials. Offline POS clients store local SQLite caches scoped strictly to your authenticated Tenant ID.</p>

<h2>4. Data Sharing &amp; Third Parties</h2>
<p>We do <strong>not</strong> sell your business or customer data. We share data only with essential infrastructure providers (hosting, email delivery, and payment gateways you explicitly enable) or when required by applicable law.</p>

<h2>5. Data Retention &amp; Deletion</h2>
<p>We retain your workspace data while your account is active and as required for accounting, legal, or backup integrity purposes. To request an export or deletion of your tenant data, contact <a href="mailto:support@arksoftsolutions.com">support@arksoftsolutions.com</a>.</p>
HTML;

        return view('legal.policy', [
            'title' => 'Privacy Policy',
            'active' => 'privacy',
            'contentHtml' => $contentHtml,
        ]);
    }

    public function programPolicy()
    {
        $contentHtml = <<<'HTML'
<h2>1. Acceptable Use &amp; Fair Use</h2>
<p>VendifyERP and Vendify POS are designed for legitimate retail, salon, clinic, repair, restaurant, and wholesale operations. Merchants must not use the Platform to:</p>
<ul>
    <li>Create automated, bulk, or dummy accounts to abuse Free Plans or trial periods.</li>
    <li>Attempt to probe, bypass, or disrupt tenant isolation, authentication, or API rate limits.</li>
    <li>Conduct illegal transactions, distribute malware, or store unlawful content.</li>
</ul>

<h2>2. POS Device Licensing &amp; Staff PIN Security</h2>
<ul>
    <li>Each POS terminal must connect using your assigned <strong>Tenant ID (UUID)</strong> and authorized staff credentials or PINs.</li>
    <li>Administrators must promptly deactivate staff accounts or rotate PINs when employees leave.</li>
</ul>

<h2>3. Offline Sync &amp; Inventory Integrity</h2>
<p>When operating Vendify POS offline, transactions are queued locally in SQLite and synchronized upon reconnection. Merchants are responsible for ensuring POS terminals connect regularly so inventory counts, shift reports, and financial ledgers remain reconciled.</p>

<h2>4. Compliance &amp; Audit Readiness</h2>
<p>Merchants operating in Kuwait and GCC jurisdictions are responsible for configuring accurate tax rates, business registration numbers, and chart-of-accounts mappings before issuing customer invoices or statutory reports.</p>

<h2>5. Policy Enforcement</h2>
<p>Violations of this Program Policy may result in rate-limiting, temporary suspension, or permanent termination of the offending workspace without prior notice in cases of security abuse.</p>
HTML;

        return view('legal.policy', [
            'title' => 'Program Policy',
            'active' => 'program',
            'contentHtml' => $contentHtml,
        ]);
    }
}
