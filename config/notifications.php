<?php

/*
|--------------------------------------------------------------------------
| Notification Definitions
|--------------------------------------------------------------------------
|
| Default notification definitions, keyed by slug. These are the shipped
| defaults. Admins may override any of them from the dashboard; an override
| is stored as a row in the `notification_messages` table and takes
| precedence over the matching definition here (see App\Services\
| NotificationDefinitions). Deleting the override ("reset") falls back to
| the default defined below.
|
| Each definition supports {placeholder} tokens in every text field. When
| sending, pass a key => value array to App\Services\Notifier::send() and
| every {key} occurrence is replaced.
|
| Channels:
|   - database : in-app notification shown in the dashboard dropdown
|   - mail     : email
|   - sms      : text message (channel is wired but currently a no-op)
|   - whatsapp : WhatsApp message (channel is wired but currently a no-op)
|
*/

$app = env('APP_NAME', 'Laravel');

return [

    'welcome' => [
        'subject' => "Welcome to {$app}, {name}",
        'mail' => "Hi {name},\n\nYour account is ready. We're glad to have you on board.\n\nIf you have any questions, just reply to this email.",
        'sms' => "Hi {name}, welcome to {$app}.",
        'whatsapp' => "Hi {name}, welcome to {$app}.",
        'channels' => ['database', 'mail'],
        'action_label' => 'Go to dashboard',
        'action_url' => '/profile',
        'placeholders' => ['name'],
    ],

    'password_reset' => [
        'subject' => 'Your password was changed',
        'mail' => "Hi {name},\n\nYour account password was just changed. If this wasn't you, please contact an administrator immediately.",
        'sms' => "Hi {name}, your {$app} password was just changed.",
        'whatsapp' => "Hi {name}, your {$app} password was just changed.",
        'channels' => ['database', 'mail'],
        'action_label' => 'Review your account',
        'action_url' => '/profile',
        'placeholders' => ['name'],
    ],

    'admin_added' => [
        'subject' => 'You have been added as an administrator',
        'mail' => "Hi {name},\n\nYou have been granted administrator access to {$app} for the {department} department by {added_by}.",
        'sms' => "Hi {name}, you are now an administrator on {$app}.",
        'whatsapp' => "Hi {name}, you are now an administrator on {$app}.",
        'channels' => ['database', 'mail'],
        'action_label' => 'Open dashboard',
        'action_url' => '/admins',
        'placeholders' => ['name', 'department', 'added_by'],
    ],

    'charges_starting_soon' => [
        'subject' => 'Charges start soon on BL {bl_number} ({client})',
        'mail' => "Remarshalling or storage charges are about to start on BL {bl_number} for {client}:\n\n{details}\n\nClear or load these containers before then to avoid the charges.",
        'sms' => 'BL {bl_number}: charges start soon on {count} container(s).',
        'whatsapp' => 'BL {bl_number} ({client}): charges start soon on {count} container(s). {details}',
        'channels' => ['database', 'mail'],
        'action_label' => 'Open BL',
        'action_url' => '/bls/{bl_id}',
        'placeholders' => ['bl_number', 'client', 'count', 'details', 'bl_id'],
    ],

    'document_requested' => [
        'subject' => 'Please upload: {type} (BL {bl_number})',
        'mail' => "Hi,\n\nWe need the {type} for BL {bl_number}. Please upload it from the BL page.\n\n{message}",
        'sms' => 'Please upload the {type} for BL {bl_number}.',
        'whatsapp' => 'Please upload the {type} for BL {bl_number}. {message}',
        'channels' => ['database', 'mail'],
        'action_label' => 'Upload document',
        'action_url' => '/bls/{bl_id}',
        'placeholders' => ['type', 'bl_number', 'bl_id', 'message'],
    ],

    'document_received' => [
        'subject' => '{client} uploaded {type} (BL {bl_number})',
        'mail' => '{client} uploaded the {type} you requested for BL {bl_number}.',
        'sms' => '{client} uploaded {type} for BL {bl_number}.',
        'whatsapp' => '{client} uploaded {type} for BL {bl_number}.',
        'channels' => ['database'],
        'action_label' => 'Open BL',
        'action_url' => '/bls/{bl_id}',
        'placeholders' => ['client', 'type', 'bl_number', 'bl_id'],
    ],
];
