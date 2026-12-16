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
            Hi {{user_name}},

            Thanks for joining {{site_name}}. Please verify your email address to activate your account.

            <a href="{{verification_url}}">Verify My Email</a>

            This link will expire in 24 hours. If you didn't create this account, you can safely ignore this email.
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

    'pro_member_registered' => [
        'label' => 'Pro Member Registration / Welcome',
        'recipients' => ['user'],
        'variables' => ['user_name', 'user_email', 'site_name'],
    ],

    // Sent from CreatesLightPostOnRegistration (App\Actions\Registration\
    // Concerns) only when a registrant chose "Share My Light" and their
    // post was actually created — never on "Share Another Time"/a blank
    // message, and never for a Gratitude Journal entry (see
    // gratitude_journal_submitted below).
    'light_post_submitted' => [
        'label' => 'Light Post Shared',
        'recipients' => ['user'],
        'variables' => ['user_name', 'light_post_url', 'site_name'],
        'default_subject' => '{{site_name}} — Your Light Post Has Been Shared',
        'default_html_body' => <<<'HTML'
            Hi {{user_name}},

            Thank you for sharing your light. Your Light Post has been posted successfully and is now live on {{site_name}}.

            <a href="{{light_post_url}}">View your Light Post</a>
            HTML,
        'default_text_body' => <<<'TEXT'
            Hi {{user_name}},

            Thank you for sharing your light. Your Light Post has been posted successfully and is now live on {{site_name}}.

            View your Light Post: {{light_post_url}}
            TEXT,
    ],

    'password_reset' => [
        'label' => 'Password Reset / Generate New Password',
        'recipients' => ['user'],
        'variables' => ['user_name', 'reset_url', 'site_name'],
        'default_subject' => '{{site_name}} — Reset Your Password',
        'default_html_body' => <<<'HTML'
            Hi {{user_name}},

            We received a request to reset your password on {{site_name}}. Click the link below to choose a new password.

            <a href="{{reset_url}}">Reset My Password</a>

            This link will expire in 60 minutes. If you didn't request this, you can safely ignore this email — your password will remain unchanged.
            HTML,
        'default_text_body' => <<<'TEXT'
            Hi {{user_name}},

            We received a request to reset your password on {{site_name}}. Use the link below to choose a new password.

            Reset my password: {{reset_url}}

            This link will expire in 60 minutes. If you didn't request this, you can safely ignore this email — your password will remain unchanged.
            TEXT,
    ],

    'profile_updated' => [
        'label' => 'Profile Update',
        'recipients' => ['user'],
        'variables' => ['user_name', 'site_name'],
    ],

    // Double opt-in (docs/SES-SNS-SETUP.md): sent from
    // SubscribeToNewsletterAction on every new/re-subscribing signup, before
    // the subscriber is actually subscribed. 'newsletter_subscribed' below
    // is sent only once ConfirmNewsletterSubscriptionAction verifies the
    // link this email contains — never at signup time.
    'newsletter_confirmation' => [
        'label' => 'Newsletter Confirmation (Double Opt-In)',
        'recipients' => ['user'],
        'variables' => ['confirmation_url', 'site_name'],
    ],

    'newsletter_subscribed' => [
        'label' => 'Newsletter Subscribed',
        'recipients' => ['user'],
        'variables' => ['subscriber_email', 'site_name'],
    ],

    'order_confirmation' => [
        'label' => 'Order Confirmation',
        'recipients' => ['user'],
        'variables' => [
            'first_name', 'user_name', 'user_email', 'item_title', 'item_type', 'item_url', 'purchase_date', 'amount_paid',
            'order_id', 'order_items', 'order_total', 'account_orders_url', 'link_validity_window', 'link_expiry_date',
            'max_downloads', 'album_zip_download_url', 'site_name',
        ],
        'default_subject' => 'Thank you for your order — {{item_title}}',
        'default_html_body' => <<<'HTML'
            Greetings and gratitude, {{first_name}},

            Thank you for bringing {{item_title}} into your world. Every purchase like yours helps this music keep reaching the people who need it — so truly, thank you for walking this path with us.

            <strong>Order summary</strong>
            {{item_title}} ({{item_type}})
            {{purchase_date}}
            Total: {{amount_paid}}
            Order #{{order_id}}

            <a href="{{account_orders_url}}">Download / Listen Now →</a>

            If your order includes a full album, you can also download the whole album as one ZIP file: <a href="{{album_zip_download_url}}">Download Full Album (ZIP) →</a>

            Your purchase is saved to your account, so you can always come back and access it from your <a href="{{account_orders_url}}">Music Library</a>. Your download access stays active until {{link_expiry_date}} ({{max_downloads}} downloads of each song you bought, or of each full-album ZIP).

            If you'd like to go deeper, the story behind {{item_title}} — what inspired it, what it means — is waiting for you on <a href="{{item_url}}">its song page</a>.

            We hope this music meets you exactly where you are.

            Walking toward the light together,
            Jacob
            All The Things Light
            HTML,
    ],

    'guest_download_access' => [
        'label' => 'Guest Download Access',
        'recipients' => ['user'],
        'variables' => [
            'first_name', 'user_name', 'user_email', 'item_title', 'item_type', 'purchase_date', 'amount_paid',
            'order_id', 'order_items', 'order_total', 'download_access_url', 'album_zip_download_url', 'link_validity_window',
            'link_expiry_date', 'max_downloads', 'register_url', 'site_name',
        ],
        'default_subject' => 'Your music from {{site_name}} is ready to download',
        'default_html_body' => <<<'HTML'
            Greetings and gratitude, {{first_name}},

            Thank you for bringing {{item_title}} into your world. We're glad this music found you.

            <strong>Order summary</strong>
            {{item_title}} ({{item_type}})
            {{purchase_date}}
            Total: {{amount_paid}}
            Order #{{order_id}}

            <a href="{{download_access_url}}">Download Now →</a>

            If your order includes a full album, you can also download the whole album as one ZIP file: <a href="{{album_zip_download_url}}">Download Full Album (ZIP) →</a>

            This download link will stay active for {{link_validity_window}} (until {{link_expiry_date}}), so save this email or download your music soon.

            One thing to know: since you checked out as a guest, this purchase isn't attached to an account — which means if you lose this email or the link expires, we won't be able to look it up for you later.

            If you'd like to avoid that (and unlock your full Music Library, Light Posts, and the rest of the community), you can <a href="{{register_url}}">create a free account →</a> any time — just use this same email address ({{user_email}}) and we'll do our best to link this purchase to it automatically.

            We hope this music meets you exactly where you are.

            Walking toward the light together,
            Jacob
            All The Things Light
            HTML,
    ],

    'contact_form_submitted' => [
        'label' => 'Contact Form',
        'recipients' => ['user', 'admin'],
        // Per recipient: the submitter receipt goes to an address anyone can
        // type, so it is given NO visitor-typed values (anti-relay —
        // SubmitContactFormAction); only the admin alert carries them.
        'variables' => [
            'user' => ['site_name'],
            'admin' => ['name', 'email', 'phone', 'message', 'site_name'],
        ],
        // Per-recipient content (EmailTemplateSeeder supports a
        // recipient-keyed array here) — the submitter gets a plain
        // acknowledgement, the admin gets the actual submitted details so
        // they can act on it; a single shared body can't serve both.
        'default_subject' => [
            'user' => '{{site_name}} — We Received Your Message',
            'admin' => '[{{site_name}}] New Contact Form Submission',
        ],
        'default_html_body' => [
            'user' => <<<'HTML'
                Hello,

                Thank you for contacting {{site_name}}. We've received your message and will get back to you as soon as we can.

                If you didn't contact us, you can safely ignore this email.
                HTML,
            'admin' => <<<'HTML'
                A new contact form submission was received on {{site_name}}.

                Name: {{name}}
                Email: {{email}}
                Phone: {{phone}}

                Message:
                {{message}}
                HTML,
        ],
        'default_text_body' => [
            'user' => <<<'TEXT'
                Hello,

                Thank you for contacting {{site_name}}. We've received your message and will get back to you as soon as we can.

                If you didn't contact us, you can safely ignore this email.
                TEXT,
            'admin' => <<<'TEXT'
                A new contact form submission was received on {{site_name}}.

                Name: {{name}}
                Email: {{email}}
                Phone: {{phone}}

                Message:
                {{message}}
                TEXT,
        ],
    ],

    // An admin's reply to a Contact Us submission
    // (App\Actions\Contact\SendContactSubmissionReplyAction, gated by
    // config('features.contact_submission_reply_enabled')). The subject is
    // whatever the admin typed. Every variable except site_name/
    // original_date is user- or admin-typed text: the action HTML-escapes it
    // for the HTML body and passes it unescaped for the subject and the
    // plain-text body. original_message arrives as one line with <br>s, so
    // it can sit inside a single <blockquote> paragraph.
    'contact_submission_reply' => [
        'label' => 'Contact Form Reply (from Admin)',
        'recipients' => ['user'],
        'variables' => ['name', 'reply_subject', 'reply_message', 'original_message', 'original_date', 'site_name'],
        'default_subject' => '{{reply_subject}}',
        'default_html_body' => <<<'HTML'
            Hi {{name}},

            {{reply_message}}

            <p style="margin:0 0 1em 0;">Warm regards,<br>The {{site_name}} team</p>

            <hr style="border:none;border-top:1px solid #e5e7eb;margin:24px 0;">

            <p style="margin:0 0 8px 0;font-size:13px;color:#6b7280;">On {{original_date}} you wrote:</p>

            <blockquote style="margin:0;padding:0 0 0 12px;border-left:3px solid #e5e7eb;font-size:13px;color:#6b7280;">{{original_message}}</blockquote>
            HTML,
        'default_text_body' => <<<'TEXT'
            Hi {{name}},

            {{reply_message}}

            Warm regards,
            The {{site_name}} team

            ---
            On {{original_date}} you wrote:

            {{original_message}}
            TEXT,
    ],

    'inspirational_resource_submitted' => [
        'label' => 'Inspirational Resource Submission',
        'recipients' => ['admin'],
        'variables' => ['submitter_name', 'submitter_email', 'subject', 'category', 'site_name'],
        'default_subject' => '[{{site_name}}] New Inspirational Resource Submission',
        'default_html_body' => <<<'HTML'
            A new inspirational resource submission was received on {{site_name}}.

            Submitted by: {{submitter_name}} ({{submitter_email}})
            Category: {{category}}
            Subject: {{subject}}

            Please review it in the admin panel.
            HTML,
        'default_text_body' => <<<'TEXT'
            A new inspirational resource submission was received on {{site_name}}.

            Submitted by: {{submitter_name}} ({{submitter_email}})
            Category: {{category}}
            Subject: {{subject}}

            Please review it in the admin panel.
            TEXT,
    ],

    // Sent to the submitter alongside (never instead of)
    // inspirational_resource_submitted above — CreateResourceSubmissionAction
    // sends both on every submission. Deliberately says "pending review",
    // never "published" — see inspirational_resource_published below for
    // the only email that says that.
    'inspirational_resource_pending' => [
        'label' => 'Inspirational Resource Received (Pending Review)',
        'recipients' => ['user'],
        // Sent to a typed-in address: no visitor-typed values (anti-relay —
        // CreateResourceSubmissionAction).
        'variables' => ['site_name'],
        'default_subject' => '{{site_name}} — We Received Your Submission',
        'default_html_body' => <<<'HTML'
            Hello,

            Thank you for your submission to {{site_name}}. It has been received and is currently awaiting review. We'll let you know as soon as it has been reviewed.

            If you didn't submit anything, you can safely ignore this email.
            HTML,
        'default_text_body' => <<<'TEXT'
            Hello,

            Thank you for your submission to {{site_name}}. It has been received and is currently awaiting review. We'll let you know as soon as it has been reviewed.

            If you didn't submit anything, you can safely ignore this email.
            TEXT,
    ],

    // Sent only from ApproveResourceSubmissionAction, the single exclusive
    // writer of ResourceSubmissionStatus::Approved — never sent for
    // Submitted/InReview.
    'inspirational_resource_published' => [
        'label' => 'Inspirational Resource Published',
        'recipients' => ['user'],
        'variables' => ['submitter_name', 'subject', 'resource_url', 'site_name'],
        'default_subject' => '{{site_name}} — Your Submission Has Been Published',
        'default_html_body' => <<<'HTML'
            Hi {{submitter_name}},

            Good news — "{{subject}}" has been approved and is now published on {{site_name}}.

            <a href="{{resource_url}}">View your published submission</a>
            HTML,
        'default_text_body' => <<<'TEXT'
            Hi {{submitter_name}},

            Good news — "{{subject}}" has been approved and is now published on {{site_name}}.

            View your published submission: {{resource_url}}
            TEXT,
    ],

    // Poetry/Prose (Light Posts) "Submit Your Writing" form — sent by
    // CreatePoetryProseSubmissionAction, same pair as the Inspirational
    // Resources ones above. There is no "published" counterpart: approving
    // a Poetry/Prose submission publishes nothing.
    'poetry_prose_submitted' => [
        'label' => 'Poetry/Prose Writing Submission',
        'recipients' => ['admin'],
        'variables' => ['submitter_name', 'submitter_email', 'subject', 'category', 'site_name'],
        'default_subject' => '[{{site_name}}] New Poetry/Prose Writing Submission',
        'default_html_body' => <<<'HTML'
            A new Poetry/Prose writing submission was received on {{site_name}}.

            Submitted by: {{submitter_name}} ({{submitter_email}})
            Category: {{category}}
            Subject: {{subject}}

            Please review it in the admin panel under Poetry/Prose → Submissions.
            HTML,
        'default_text_body' => <<<'TEXT'
            A new Poetry/Prose writing submission was received on {{site_name}}.

            Submitted by: {{submitter_name}} ({{submitter_email}})
            Category: {{category}}
            Subject: {{subject}}

            Please review it in the admin panel under Poetry/Prose → Submissions.
            TEXT,
    ],

    'poetry_prose_submission_pending' => [
        'label' => 'Poetry/Prose Writing Received (Pending Review)',
        'recipients' => ['user'],
        // Sent to a typed-in address: no visitor-typed values (anti-relay —
        // CreatePoetryProseSubmissionAction).
        'variables' => ['site_name'],
        'default_subject' => '{{site_name}} — We Received Your Writing',
        'default_html_body' => <<<'HTML'
            Hello,

            Thank you for sharing your writing with {{site_name}}. It has been received and is currently awaiting review.

            If you didn't submit anything, you can safely ignore this email.
            HTML,
        'default_text_body' => <<<'TEXT'
            Hello,

            Thank you for sharing your writing with {{site_name}}. It has been received and is currently awaiting review.

            If you didn't submit anything, you can safely ignore this email.
            TEXT,
    ],

    // Sent only when an admin approves a Poetry/Prose submission
    // (ChangePoetryProseSubmissionStatusAction) — the counterpart of
    // inspirational_resource_published, minus a link: approving a
    // Poetry/Prose submission publishes no page of its own.
    'poetry_prose_submission_approved' => [
        'label' => 'Poetry/Prose Writing Approved',
        'recipients' => ['user'],
        'variables' => ['submitter_name', 'subject', 'site_name'],
        'default_subject' => '{{site_name}} — Your Writing Has Been Approved',
        'default_html_body' => <<<'HTML'
            Hi {{submitter_name}},

            Good news — "{{subject}}" has been reviewed and approved by the {{site_name}} team.

            Thank you for sharing your words with us.
            HTML,
        'default_text_body' => <<<'TEXT'
            Hi {{submitter_name}},

            Good news — "{{subject}}" has been reviewed and approved by the {{site_name}} team.

            Thank you for sharing your words with us.
            TEXT,
    ],

    'review_published' => [
        'label' => 'Review Published',
        'recipients' => ['user'],
        // 'rating' dropped 2026-09-02 — the public form no longer collects
        // one (see App\Actions\Review\SubmitReviewAction's own docblock).
        // Confirmed safe: no EmailTemplate row existed yet for this key in
        // this environment, so no admin-customized copy referenced it.
        'variables' => ['user_name', 'title', 'review_url', 'site_name'],
        'default_subject' => '{{site_name}} — Your Review Has Been Published',
        'default_html_body' => <<<'HTML'
            Hi {{user_name}},

            Good news — your review of "{{title}}" has been published on {{site_name}}.

            <a href="{{review_url}}">View it now</a>
            HTML,
        'default_text_body' => <<<'TEXT'
            Hi {{user_name}},

            Good news — your review of "{{title}}" has been published on {{site_name}}.

            View it now: {{review_url}}
            TEXT,
    ],

    // Sent from CreateGratitudeJournalEntryAction on every successful save,
    // regardless of visibility (Public or Private) — an acknowledgement,
    // never the journal content itself. Distinct from
    // gratitude_journal_reminder below (a scheduled nudge to write an
    // entry, not a response to one).
    'gratitude_journal_submitted' => [
        'label' => 'Gratitude Journal Entry Submitted',
        'recipients' => ['user'],
        'variables' => ['user_name', 'visibility_label', 'journal_url', 'site_name'],
        'default_subject' => '{{site_name}} — Your Gratitude Journal Entry Was Saved',
        'default_html_body' => <<<'HTML'
            Hi {{user_name}},

            Thank you for taking a moment to reflect. Your Gratitude Journal entry has been saved successfully as {{visibility_label}}.

            <a href="{{journal_url}}">View your Gratitude Journal</a>
            HTML,
        'default_text_body' => <<<'TEXT'
            Hi {{user_name}},

            Thank you for taking a moment to reflect. Your Gratitude Journal entry has been saved successfully as {{visibility_label}}.

            View your Gratitude Journal: {{journal_url}}
            TEXT,
    ],

    // Sent from App\Actions\Review\FlagReviewAction whenever a member 🚩
    // reports a comment for the first time (a repeat report from the same
    // user is a silent no-op, never re-sent) — to both the comment's author
    // and every admin-role user, per-recipient content like
    // contact_form_submitted above (the author gets a neutral notice, the
    // admin gets the actual report details so they can act on it).
    'review_comment_flagged' => [
        'label' => 'Comment Flagged',
        'recipients' => ['user', 'admin'],
        'variables' => ['commenter_name', 'commenter_email', 'comment_content', 'content_title', 'content_url', 'flagged_by_name', 'flagged_by_email', 'site_name'],
        'default_subject' => [
            'user' => '{{site_name}} — Your Comment Has Been Reported for Review',
            'admin' => '[{{site_name}}] A Comment Was Reported',
        ],
        'default_html_body' => [
            'user' => <<<'HTML'
                Hi {{commenter_name}},

                A member has reported your comment on "{{content_title}}" for review. Our team will take a look and follow up if any action is needed.

                Your comment:

                "{{comment_content}}"
                HTML,
            'admin' => <<<'HTML'
                A comment was reported on {{site_name}}.

                Reported by: {{flagged_by_name}} ({{flagged_by_email}})
                Comment by: {{commenter_name}} ({{commenter_email}})
                On: {{content_title}}

                Comment:
                "{{comment_content}}"

                Please review it in the admin panel under Community &rarr; Admin Reviews.
                HTML,
        ],
        'default_text_body' => [
            'user' => <<<'TEXT'
                Hi {{commenter_name}},

                A member has reported your comment on "{{content_title}}" for review. Our team will take a look and follow up if any action is needed.

                Your comment:

                "{{comment_content}}"
                TEXT,
            'admin' => <<<'TEXT'
                A comment was reported on {{site_name}}.

                Reported by: {{flagged_by_name}} ({{flagged_by_email}})
                Comment by: {{commenter_name}} ({{commenter_email}})
                On: {{content_title}}

                Comment:
                "{{comment_content}}"

                Please review it in the admin panel under Community -> Admin Reviews.
                TEXT,
        ],
    ],

    // Sent from App\Actions\GratitudeJournal\FlagGratitudeJournalEntryAction
    // whenever a member 🚩 reports a Gratitude Journal shared-feed entry
    // for the first time (a repeat report from the same user is a silent
    // no-op, never re-sent) — to both the entry's author and every
    // admin-role user, mirroring review_comment_flagged above exactly
    // (Gratitude Journal has no separate comment row to flag, so the entry
    // itself is the reported content).
    'gratitude_journal_entry_flagged' => [
        'label' => 'Gratitude Journal Entry Flagged',
        'recipients' => ['user', 'admin'],
        'variables' => ['entry_author_name', 'entry_author_email', 'entry_content', 'content_url', 'flagged_by_name', 'flagged_by_email', 'site_name'],
        'default_subject' => [
            'user' => '{{site_name}} — Your Gratitude Journal Entry Has Been Reported for Review',
            'admin' => '[{{site_name}}] A Gratitude Journal Entry Was Reported',
        ],
        'default_html_body' => [
            'user' => <<<'HTML'
                Hi {{entry_author_name}},

                A member has reported your Gratitude Journal entry on the shared feed for review. Our team will take a look and follow up if any action is needed.

                Your entry:

                "{{entry_content}}"
                HTML,
            'admin' => <<<'HTML'
                A Gratitude Journal entry was reported on {{site_name}}.

                Reported by: {{flagged_by_name}} ({{flagged_by_email}})
                Entry by: {{entry_author_name}} ({{entry_author_email}})

                Entry:
                "{{entry_content}}"

                Please review it in the admin panel under Community &rarr; Flagged Journal Entries.
                HTML,
        ],
        'default_text_body' => [
            'user' => <<<'TEXT'
                Hi {{entry_author_name}},

                A member has reported your Gratitude Journal entry on the shared feed for review. Our team will take a look and follow up if any action is needed.

                Your entry:

                "{{entry_content}}"
                TEXT,
            'admin' => <<<'TEXT'
                A Gratitude Journal entry was reported on {{site_name}}.

                Reported by: {{flagged_by_name}} ({{flagged_by_email}})
                Entry by: {{entry_author_name}} ({{entry_author_email}})

                Entry:
                "{{entry_content}}"

                Please review it in the admin panel under Community -> Flagged Journal Entries.
                TEXT,
        ],
    ],

    'gratitude_journal_reminder' => [
        'label' => 'Gratitude Journal Reminder',
        'recipients' => ['user'],
        // Sent by SendGratitudeJournalRemindersCommand on the 1–7 per week
        // a member chose in their Gratitude Journal preferences (never
        // while reminders are Off). frequency_label is "Daily", "Weekly",
        // "Twice-Weekly", "Three-Times-Weekly" … — see
        // App\Shared\Support\Users\GratitudeReminderPreference::emailLabel().
        'variables' => ['user_name', 'journal_url', 'frequency_label', 'site_name'],
        'default_subject' => '{{site_name}} — A Gentle Reminder for Your Gratitude Journal',
        'default_html_body' => <<<'HTML'
            Hi {{user_name}},

            This is your {{frequency_label}} reminder to take a moment for gratitude. Even a few words can help you reflect on the good in your day.

            <a href="{{journal_url}}">Write in your Gratitude Journal</a>
            HTML,
        'default_text_body' => <<<'TEXT'
            Hi {{user_name}},

            This is your {{frequency_label}} reminder to take a moment for gratitude. Even a few words can help you reflect on the good in your day.

            Write in your Gratitude Journal: {{journal_url}}
            TEXT,
    ],

    // New-content alerts: sent once to every Active member (never to a
    // single submitter) by App\Jobs\Notifications\SendNewContentAlertJob,
    // the first time the item becomes member-visible — see
    // App\Shared\Services\Notifications\NewContentAlerter. Distinct from
    // inspirational_resource_published above, which only tells the
    // submitter their own resource was approved.
    'new_music_published' => [
        'label' => 'New Music Published',
        'recipients' => ['user'],
        // release_type is "album" or "single".
        'variables' => ['user_name', 'release_title', 'release_type', 'release_url', 'site_name'],
        'default_subject' => '{{site_name}} — New Music: {{release_title}}',
        'default_html_body' => <<<'HTML'
            Hi {{user_name}},

            New music has just been released on {{site_name}}: "{{release_title}}" ({{release_type}}).

            <a href="{{release_url}}">Listen now</a>

            Thank you for being part of our community.
            HTML,
        'default_text_body' => <<<'TEXT'
            Hi {{user_name}},

            New music has just been released on {{site_name}}: "{{release_title}}" ({{release_type}}).

            Listen now: {{release_url}}

            Thank you for being part of our community.
            TEXT,
    ],

    'new_podcast_episode_published' => [
        'label' => 'New Podcast Published',
        'recipients' => ['user'],
        'variables' => ['user_name', 'episode_title', 'podcast_title', 'episode_url', 'site_name'],
        'default_subject' => '{{site_name}} — New Podcast Episode: {{episode_title}}',
        'default_html_body' => <<<'HTML'
            Hi {{user_name}},

            A new episode of {{podcast_title}} is now available on {{site_name}}: "{{episode_title}}".

            <a href="{{episode_url}}">Listen to the episode</a>

            Thank you for being part of our community.
            HTML,
        'default_text_body' => <<<'TEXT'
            Hi {{user_name}},

            A new episode of {{podcast_title}} is now available on {{site_name}}: "{{episode_title}}".

            Listen to the episode: {{episode_url}}

            Thank you for being part of our community.
            TEXT,
    ],

    'new_inspirational_resource_published' => [
        'label' => 'New Inspirational Resource Published',
        'recipients' => ['user'],
        'variables' => ['user_name', 'resource_title', 'resource_category', 'resource_url', 'site_name'],
        'default_subject' => '{{site_name}} — New Inspirational Resource: {{resource_title}}',
        'default_html_body' => <<<'HTML'
            Hi {{user_name}},

            A new inspirational resource has been added to {{site_name}}: "{{resource_title}}".

            <a href="{{resource_url}}">View the resource</a>

            Thank you for being part of our community.
            HTML,
        'default_text_body' => <<<'TEXT'
            Hi {{user_name}},

            A new inspirational resource has been added to {{site_name}}: "{{resource_title}}".

            View the resource: {{resource_url}}

            Thank you for being part of our community.
            TEXT,
    ],

];
