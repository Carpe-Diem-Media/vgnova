<?php
declare(strict_types=1);

// Source preparation only: execute solely after separate review and authorization under PE-007.
require_once dirname(__DIR__) . '/voelgoed-platform-core/includes/Runtime/RuntimeMutationSession.php';
vg_runtime_mutation_assert_session('vgnova-local-10039');
require_once __DIR__ . '/bricks-tree-writer.php';
require_once __DIR__ . '/vgn86-recovery.php';

/** Execute through the original connection: wpdb::query reconnects and retries after server loss. */
function vgn86_sql(mysqli $db, string $sql, string $types = '', array $params = []): mysqli_stmt
{
    $stmt = $db->prepare($sql);
    if (! $stmt) throw new Vgn86RecoveryException('Database statement preparation failed.');
    if ($types !== '' && ! $stmt->bind_param($types, ...$params)) throw new Vgn86RecoveryException('Database statement binding failed.');
    if (! $stmt->execute()) throw new Vgn86RecoveryException('Database statement failed.');
    return $stmt;
}

$result = ['ok' => false, 'stage' => 'preflight'];
$transaction = false;
try {
    if (! defined('WP_CLI') || WP_CLI !== true || ! defined('BRICKS_VERSION') || BRICKS_VERSION !== '2.5'
        || realpath(ABSPATH) !== '/home/jcschoeman96/Local Sites/voelgoed-novamira/app/public'
        || home_url('/') !== 'http://localhost:10039/' || site_url('/') !== 'http://localhost:10039/'
        || ! isset($args) || count($args) !== 2 || ! current_user_can('edit_post', 124)
        || ! Bricks\Capabilities::current_user_can_use_builder(124)
        || Bricks\Database::get_setting('cssLoading') === 'file') {
        throw new Vgn86RecoveryException('Target, runtime, permissions or CSS mode does not match recovery scope.');
    }
    $plan = VgBricksTreeWriter::loadPrivatePlan($args[0], $args[1]);
    $baselineHash = hash('sha256', serialize($plan['baseline'] ?? null));
    $profile = Vgn86Recovery::baselineProfile($baselineHash);
    Vgn86Recovery::validate($plan, $baselineHash);
    global $wpdb;
    // SQL is limited to the exact template tree and modified timestamps. InnoDB and row locks are mandatory.
    foreach ([$wpdb->posts, $wpdb->postmeta] as $table) {
        $engine = $wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table));
        if ($engine !== 'InnoDB') throw new Vgn86RecoveryException('Transactional WordPress tables are required.');
    }
    vg_runtime_mutation_assert_session('vgnova-local-10039');
    $db = $wpdb->dbh;
    if (! $db instanceof mysqli || ! $db->begin_transaction()) throw new Vgn86RecoveryException('Could not start recovery transaction.');
    $transaction = true;
    $postResult = vgn86_sql($db, "SELECT ID, post_type, post_status, post_modified, post_modified_gmt FROM {$wpdb->posts} WHERE ID = ? FOR UPDATE", 'i', [124])->get_result();
    $post = $postResult->fetch_assoc();
    $rows = vgn86_sql($db, "SELECT meta_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = ? AND meta_key IN (?, ?, ?) FOR UPDATE", 'isss', [124, BRICKS_DB_PAGE_CONTENT, BRICKS_DB_TEMPLATE_TYPE, BRICKS_DB_EDITOR_MODE])->get_result()->fetch_all(MYSQLI_ASSOC);
    if (! is_array($post) || (int) $post['ID'] !== 124 || $post['post_type'] !== 'bricks_template' || $post['post_status'] !== 'publish' || count($rows) !== 3) {
        throw new Vgn86RecoveryException('Template identity or metadata row count changed.');
    }
    $meta = [];
    foreach ($rows as $row) {
        if (isset($meta[$row['meta_key']])) throw new Vgn86RecoveryException('Duplicate template metadata.');
        $meta[$row['meta_key']] = $row;
    }
    if (($meta[BRICKS_DB_TEMPLATE_TYPE]['meta_value'] ?? null) !== 'wc_product'
        || ! isset($meta[BRICKS_DB_PAGE_CONTENT], $meta[BRICKS_DB_EDITOR_MODE])) {
        throw new Vgn86RecoveryException('Template type or metadata changed.');
    }
    Vgn86Recovery::assertCurrent($plan, [
        'tree' => maybe_unserialize($meta[BRICKS_DB_PAGE_CONTENT]['meta_value']),
        'modified' => $post['post_modified'], 'modified_gmt' => $post['post_modified_gmt'],
        'editor_mode' => $meta[BRICKS_DB_EDITOR_MODE]['meta_value'],
    ]);
    $result['stage'] = 'transaction';
    vg_runtime_mutation_assert_session('vgnova-local-10039');
    if ($wpdb->dbh !== $db) throw new Vgn86RecoveryException('Database connection changed; recovery stopped.');
    $baseline = serialize($plan['baseline']);
    vgn86_sql($db, "UPDATE {$wpdb->postmeta} SET meta_value = ? WHERE meta_id = ?", 'si', [$baseline, (int) $meta[BRICKS_DB_PAGE_CONTENT]['meta_id']]);
    vgn86_sql($db, "UPDATE {$wpdb->posts} SET post_modified = ?, post_modified_gmt = ? WHERE ID = ?", 'ssi', [$profile['modified'], $profile['modified_gmt'], 124]);
    $stored = vgn86_sql($db, "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_id = ?", 'i', [(int) $meta[BRICKS_DB_PAGE_CONTENT]['meta_id']])->get_result()->fetch_assoc();
    $dates = vgn86_sql($db, "SELECT post_modified, post_modified_gmt FROM {$wpdb->posts} WHERE ID = ?", 'i', [124])->get_result()->fetch_assoc();
    if (($stored['meta_value'] ?? null) !== $baseline || $dates !== ['post_modified' => $profile['modified'], 'post_modified_gmt' => $profile['modified_gmt']]) {
        throw new Vgn86RecoveryException('Transactional recovery readback failed.');
    }
    vg_runtime_mutation_assert_session('vgnova-local-10039');
    if ($wpdb->dbh !== $db) throw new Vgn86RecoveryException('Database connection changed; recovery stopped.');
    $result['stage'] = 'commit_uncertain';
    $transaction = false; // Never retry or issue rollback after an attempted COMMIT.
    if (! $db->commit()) throw new Vgn86RecoveryException('Commit result uncertain; stop and inspect read-only.');
    clean_post_cache(124);
    $result['stage'] = 'post_commit_readback';
    $readback = get_post_meta(124, BRICKS_DB_PAGE_CONTENT, false);
    $postReadback = get_post(124);
    Vgn86Recovery::assertRestored($plan['baseline'], [
        'trees' => $readback,
        'modified' => $postReadback instanceof WP_Post ? $postReadback->post_modified : null,
        'modified_gmt' => $postReadback instanceof WP_Post ? $postReadback->post_modified_gmt : null,
        'template_types' => get_post_meta(124, BRICKS_DB_TEMPLATE_TYPE, false),
        'editor_modes' => get_post_meta(124, BRICKS_DB_EDITOR_MODE, false),
    ], $profile);
    $result = ['ok' => true, 'stage' => 'complete', 'tree_sha256' => $baselineHash];
} catch (Throwable $error) {
    if ($transaction) {
        try { $db->rollback(); } catch (Throwable) {}
    }
    $result['error'] = $error instanceof Vgn86RecoveryException || $error instanceof VgBricksTreeWriterException ? $error->getMessage() : 'Unexpected failure; stop and inspect read-only.';
}
echo wp_json_encode($result, JSON_UNESCAPED_SLASHES) . "\n";
if (! $result['ok']) exit(1);
