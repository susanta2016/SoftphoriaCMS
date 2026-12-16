<?php

/*
|--------------------------------------------------------------------------
| Email Template registry (Website Setup, docs/ARCHITECTURE.md §16.5/§16.6)
|--------------------------------------------------------------------------
|
| The single source of truth for which notification_key/recipient_type
| rows EmailTemplateSeeder creates and which {{variable}} tokens
| EmailTemplateResource displays as available for each key. Only events
| that map to functionality that already exists or is explicitly approved
| for Phase 1 are listed here — a future module adds its own entry (and a
| seeder row) only once it ships and its notification copy is approved,
| never ahead of time.
|
| 'recipients' lists which EmailRecipientType variants this key has.
|
*/

return [

    'email_verification' => [
        'label' => 'Verify Email',
        'recipients' => ['user'],
        'variables' => ['user_name', 'verification_url', 'site_name'],
        'default_subject' => '{{site_name}} — Verify Your Email Address',
        'default_html_body' => <<<'HTML'
            <p>Hi {{user_name}},</p>
            <p>Thanks for joining {{site_name}}. Please verify your email address to activate your account.</p>
            <p style="margin:28px 0;text-align:center;"><a href="{{verification_url}}" class="button" style="display:inline-block;background-color:#2563eb;border:solid #2563eb;border-width:13px 28px;border-radius:8px;color:#ffffff;font-weight:600;line-height:20px;text-decoration:none;">Verify My Email</a></p>
            <p>This link will expire in 24 hours. If you didn't create this account, you can safely ignore this email.</p>
            <p style="font-size:14px;line-height:22px;color:#64748b;">If the button doesn't work, copy and paste this link into your browser:<br><a href="{{verification_url}}" style="color:#2563eb;word-break:break-all;">{{verification_url}}</a></p>
            HTML,
        // The body shipped before EMAIL-001's button. A row still holding
        // exactly this (never edited) is upgraded by EmailTemplateSeeder.
        'previous_default_html_body' => <<<'HTML'
            <p>Hi {{user_name}},</p>
            <p>Thanks for joining {{site_name}}. Please verify your email address to activate your account.</p>
            <p><a href="{{verification_url}}">Verify My Email</a></p>
            <p>This link will expire in 24 hours. If you didn't create this account, you can safely ignore this email.</p>
            HTML,
        'default_text_body' => <<<'TEXT'
            Hi {{user_name}},

            Thanks for joining {{site_name}}. Please verify your email address to activate your account.

            Verify my email: {{verification_url}}

            This link will expire in 24 hours. If you didn't create this account, you can safely ignore this email.
            TEXT,
    ],

    'user_registered' => [
        'label' => 'New Registration / Welcome',
        'recipients' => ['user', 'admin'],
        'variables' => ['user_name', 'user_email', 'site_name'],
    ],

    'password_reset' => [
        'label' => 'Password Reset / Generate New Password',
        'recipients' => ['user'],
        'variables' => ['user_name', 'reset_url', 'site_name'],
        'default_subject' => '{{site_name}} — Reset Your Password',
        'default_html_body' => <<<'HTML'
            <p>Hi {{user_name}},</p>
            <p>We received a request to reset your password on {{site_name}}. Click the link below to choose a new password.</p>
            <p style="margin:28px 0;text-align:center;"><a href="{{reset_url}}" class="button" style="display:inline-block;background-color:#2563eb;border:solid #2563eb;border-width:13px 28px;border-radius:8px;color:#ffffff;font-weight:600;line-height:20px;text-decoration:none;">Reset My Password</a></p>
            <p>If you didn't request this, you can safely ignore this email — your password will remain unchanged.</p>
            <p style="font-size:14px;line-height:22px;color:#64748b;">If the button doesn't work, copy and paste this link into your browser:<br><a href="{{reset_url}}" style="color:#2563eb;word-break:break-all;">{{reset_url}}</a></p>
            HTML,
        'previous_default_html_body' => <<<'HTML'
            <p>Hi {{user_name}},</p>
            <p>We received a request to reset your password on {{site_name}}. Click the link below to choose a new password.</p>
            <p><a href="{{reset_url}}">Reset My Password</a></p>
            <p>If you didn't request this, you can safely ignore this email — your password will remain unchanged.</p>
            HTML,
        'default_text_body' => <<<'TEXT'
            Hi {{user_name}},

            We received a request to reset your password on {{site_name}}. Use the link below to choose a new password.

            Reset my password: {{reset_url}}

            If you didn't request this, you can safely ignore this email — your password will remain unchanged.
            TEXT,
    ],

    'profile_updated' => [
        'label' => 'Profile Update',
        'recipients' => ['user'],
        'variables' => ['user_name', 'site_name'],
    ],

    // Double opt-in (2026-12-15): sent on signup; the link opens a page
    // with a "Confirm Subscription" button. Nothing is subscribed until
    // that button is pressed.
    'newsletter_confirmation' => [
        'label' => 'Newsletter Confirmation (Double Opt-In)',
        'recipients' => ['user'],
        'variables' => ['confirmation_url', 'site_name'],
        'default_subject' => '{{site_name}} — Please Confirm Your Newsletter Subscription',
        'default_html_body' => <<<'HTML'
            <p>Hi,</p>
            <p>Someone (hopefully you) asked to subscribe this email address to the {{site_name}} newsletter. To confirm, open the link below and press <strong>Confirm Subscription</strong>.</p>
            <p style="margin:28px 0;text-align:center;"><a href="{{confirmation_url}}" class="button" style="display:inline-block;background-color:#2563eb;border:solid #2563eb;border-width:13px 28px;border-radius:8px;color:#ffffff;font-weight:600;line-height:20px;text-decoration:none;">Confirm My Subscription</a></p>
            <p>This link expires in 48 hours. If you didn't sign up, simply ignore this email — you won't be subscribed and won't hear from us again.</p>
            <p style="font-size:14px;line-height:22px;color:#64748b;">If the button doesn't work, copy and paste this link into your browser:<br><a href="{{confirmation_url}}" style="color:#2563eb;word-break:break-all;">{{confirmation_url}}</a></p>
            HTML,
    ],

    // Sent once, only after the subscriber confirmed (welcome email).
    'newsletter_subscribed' => [
        'label' => 'Newsletter Subscribed (Welcome)',
        'recipients' => ['user'],
        'variables' => ['subscriber_email', 'site_name'],
    ],

    'contact_form_submitted' => [
        'label' => 'Contact Form',
        'recipients' => ['user', 'admin'],
        // Per recipient: the submitter receipt goes to an address anyone can
        // type, so it is given NO visitor-typed values (anti-relay —
        // SubmitContactRequestAction); only the admin alert carries them.
        'variables' => [
            'user' => ['site_name'],
            'admin' => ['name', 'email', 'phone', 'subject', 'message', 'site_name', 'page_url', 'page_title', 'lead_source', 'cta_label', 'referrer'],
        ],
        // The admin notification carries the actual submission; the user
        // receipt is a plain acknowledgement.
        'default_subject' => [
            'user' => '{{site_name}} — We Received Your Message',
            'admin' => '[{{site_name}}] New contact message from {{name}}',
        ],
        'default_text_body' => [
            'user' => <<<'TEXT'
                Hello,

                Thank you for contacting {{site_name}}. We've received your message and will get back to you as soon as we can.

                If you didn't contact us, you can safely ignore this email.
                TEXT,
        ],
        'default_html_body' => [
            'user' => <<<'HTML'
                <p>Hello,</p>
                <p>Thank you for contacting {{site_name}}. We've received your message and will get back to you as soon as we can.</p>
                <p>If you didn't contact us, you can safely ignore this email.</p>
                HTML,
            'admin' => <<<'HTML'
            <p>New contact message on {{site_name}}.</p>
            <p><strong>Name:</strong> {{name}}<br><strong>Email:</strong> {{email}}<br><strong>Phone:</strong> {{phone}}<br><strong>Subject:</strong> {{subject}}</p>
            <p><strong>Message:</strong><br>{{message}}</p>
            <p><strong>Sent from:</strong> {{page_title}}<br>{{page_url}}<br><strong>Form:</strong> {{lead_source}}<br><strong>Button clicked:</strong> {{cta_label}}<br><strong>Arrived from:</strong> {{referrer}}</p>
            HTML],
        // The admin body shipped before lead context existed. A row still
        // holding exactly this (never edited) is upgraded by
        // EmailTemplateSeeder; an edited one is left alone.
        'previous_default_html_body' => ['admin' => <<<'HTML'
            <p>New contact message on {{site_name}}.</p>
            <p><strong>Name:</strong> {{name}}<br><strong>Email:</strong> {{email}}<br><strong>Phone:</strong> {{phone}}<br><strong>Subject:</strong> {{subject}}</p>
            <p><strong>Message:</strong><br>{{message}}</p>
            HTML],
    ],

];
