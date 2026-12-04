<?php
declare(strict_types=1);

// Live changes are counted per topic so a view refreshes only for what it shows: a website visitor or a
// wallet sync must not reload the Overview or the purchase order screens; orders still reach them.

require dirname(__DIR__) . '/analytics-bootstrap.php';

function live_topics_expect(string $expected, string $reason): void
{
    $actual = analyticsLiveTopicForReason($reason);
    if ($actual === $expected) return;
    fwrite(STDERR, sprintf("%s should be %s, got %s\n", $reason, $expected, $actual));
    exit(1);
}

foreach (['orders_webhook', 'marketplace_library', 'website_order_created', 'website_order_paid', 'website_order_removed',
    'website_label_uploaded', 'website_deadline_updated', 'website_publication_failed', 'website_order_listed', 'website_status_callback'] as $reason) {
    live_topics_expect('orders', $reason);
}
foreach (['wallet_transaction_sync', 'tiktok_withdrawal_sync', 'wallet_release_sync', 'wallet_release_backfill', 'wallet_balance_anchor',
    'wallet_release', 'wallet_backtrack', 'wallet_backtrack_cancelled', 'wallet_release_undo'] as $reason) {
    live_topics_expect('wallet', $reason);
}
foreach (['analytics_event', 'analytics_purge', 'affiliate_update'] as $reason) live_topics_expect('analytics', $reason);
foreach (['website_settings', 'hard_set_activated', 'hard_set_automation_paused', 'hard_set_automation_resumed'] as $reason) live_topics_expect('settings', $reason);
live_topics_expect('other', 'update');
if (ANALYTICS_LIVE_TOPICS !== ['orders', 'wallet', 'analytics', 'settings', 'other']) {
    fwrite(STDERR, "The topic list changed without the dashboard.\n");
    exit(1);
}

// The dashboard maps reasons the same way when an older server sends no topics.
$admin = (string) file_get_contents(dirname(__DIR__) . '/admin.js');
foreach (["if (reason.startsWith('wallet') || reason.includes('withdrawal')) return 'wallet';",
    "if (reason.includes('setting') || reason.startsWith('hard_set')) return 'settings';",
    "if (reason.startsWith('analytics') || reason.startsWith('affiliate')) return 'analytics';"] as $line) {
    if (!str_contains($admin, $line)) {
        fwrite(STDERR, "admin.js no longer maps: {$line}\n");
        exit(1);
    }
}

fwrite(STDOUT, "live-topics-test: ok\n");
