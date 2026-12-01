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

    'community_join_requested' => [
        'subject' => '{alias} asked to join {space}',
        'mail' => "{alias} asked to join {space}. Review the request from the space's member list.",
        'sms' => '{alias} asked to join {space}.',
        'whatsapp' => '{alias} asked to join {space}.',
        'channels' => ['database'],
        'action_label' => 'Open space',
        'action_url' => '/community/spaces/{slug}',
        'placeholders' => ['alias', 'space', 'slug'],
    ],

    'community_join_approved' => [
        'subject' => 'You are in: {space}',
        'mail' => "Hi {name},\n\nYour request to join {space} was approved. Say hello!",
        'sms' => 'Hi {name}, you can now take part in {space}.',
        'whatsapp' => 'Hi {name}, you can now take part in {space}.',
        'channels' => ['database', 'mail'],
        'action_label' => 'Open space',
        'action_url' => '/community/spaces/{slug}',
        'placeholders' => ['name', 'space', 'slug'],
    ],

    'community_post_answered' => [
        'subject' => '{alias} {action} "{title}"',
        'mail' => '{alias} {action} your post "{title}".',
        'sms' => '{alias} {action} your post "{title}".',
        'whatsapp' => '{alias} {action} your post "{title}".',
        'channels' => ['database'],
        'action_label' => 'Read it',
        'action_url' => '/community/posts/{post_id}',
        'placeholders' => ['alias', 'action', 'title', 'post_id'],
    ],

    'community_answer_accepted' => [
        'subject' => 'Your answer was accepted',
        'mail' => 'Your answer on "{title}" was marked as the one that helped. Thank you!',
        'sms' => 'Your answer on "{title}" was accepted.',
        'whatsapp' => 'Your answer on "{title}" was accepted.',
        'channels' => ['database'],
        'action_label' => 'View answer',
        'action_url' => '/community/posts/{post_id}',
        'placeholders' => ['title', 'post_id'],
    ],

    'community_comment_added' => [
        'subject' => '{alias} commented on "{title}"',
        'mail' => '{alias} left a comment on "{title}".',
        'sms' => '{alias} commented on "{title}".',
        'whatsapp' => '{alias} commented on "{title}".',
        'channels' => ['database'],
        'action_label' => 'Read comment',
        'action_url' => '/community/posts/{post_id}',
        'placeholders' => ['alias', 'title', 'post_id'],
    ],

    'community_thread_activity' => [
        'subject' => '{alias} {action} "{title}"',
        'mail' => '{alias} {action} "{title}", a post you follow.',
        'sms' => '{alias} {action} "{title}".',
        'whatsapp' => '{alias} {action} "{title}".',
        'channels' => ['database'],
        'action_label' => 'See what’s new',
        'action_url' => '/community/posts/{post_id}',
        'placeholders' => ['alias', 'action', 'title', 'post_id'],
    ],

    'community_report_received' => [
        'subject' => 'New report in {space}',
        'mail' => 'A member reported something in {space}: {reason}. Please take a look.',
        'sms' => 'New report in {space}: {reason}.',
        'whatsapp' => 'New report in {space}: {reason}.',
        'channels' => ['database'],
        'action_label' => 'Review reports',
        'action_url' => '/community/moderation',
        'placeholders' => ['space', 'reason', 'post_id'],
    ],

    'community_content_hidden' => [
        'subject' => 'A moderator hid your {kind}',
        'mail' => "A moderator hid your {kind}. Reason: {reason}\n\nYou can still see it, and you're welcome to edit it.",
        'sms' => 'A moderator hid your {kind}: {reason}',
        'whatsapp' => 'A moderator hid your {kind}: {reason}',
        'channels' => ['database'],
        'action_label' => 'See it',
        'action_url' => '/community/posts/{post_id}',
        'placeholders' => ['kind', 'reason', 'post_id'],
    ],

    'community_posting_paused' => [
        'subject' => 'Your community posting is paused',
        'mail' => "Your posting in the community is paused until {until}. Reason: {reason}\n\nYou can still read everything in your spaces.",
        'sms' => 'Your community posting is paused until {until}.',
        'whatsapp' => 'Your community posting is paused until {until}.',
        'channels' => ['database', 'mail'],
        'action_label' => 'Open the community',
        'action_url' => '/community',
        'placeholders' => ['until', 'reason'],
    ],

];
