<?php
/** Local staging ballot only. Verification goes to LocalWP Mailpit. */
function vg_readers_choice_edition(int $id): bool
{
    $page = get_post($id);
    return wp_get_environment_type() === 'local' && function_exists('get_field') && function_exists('vg_programme_role')
        && $page instanceof WP_Post && vg_programme_role($page) === 'edition' && vg_programme_visible($id);
}

function vg_readers_choice_open(int $id): bool
{
    if (!vg_readers_choice_edition($id)) {
        return false;
    }
    $start = get_field('programme_vote_open', $id, false);
    $end = get_field('programme_vote_close', $id, false);
    $valid = static function ($date): bool {
        return is_string($date) && preg_match('/^\d{8}$/D', $date)
            && checkdate((int) substr($date, 4, 2), (int) substr($date, 6, 2), (int) substr($date, 0, 4));
    };
    $today = current_time('Ymd');
    return $valid($start) && $valid($end) && $start <= $end && $start <= $today && $today <= $end;
}

function vg_readers_choice_finalists(int $id): array
{
    $ids = get_field('programme_finalists', $id) ?: [];
    return array_values(array_filter(array_unique(array_map('intval', (array) $ids)), static function ($candidate) {
        $post = get_post($candidate);
        return $post instanceof WP_Post && $post->post_type === 'post' && vg_programme_visible($candidate);
    }));
}

function vg_readers_choice_token(int $edition, int $finalist, string $email): string
{
    $identity = hash_hmac('sha256', $edition . ':' . strtolower(trim($email)), wp_salt('auth'));
    $payload = implode(':', [$edition, $finalist, time() + HOUR_IN_SECONDS, $identity]);
    return rtrim(strtr(base64_encode($payload), '+/', '-_'), '=') . '.' . hash_hmac('sha256', $payload, wp_salt('auth'));
}

function vg_readers_choice_verify(string $token): ?array
{
    $parts = explode('.', $token);
    if (count($parts) !== 2 || !preg_match('/^[A-Za-z0-9_-]+$/D', $parts[0]) || !preg_match('/^[a-f0-9]{64}$/D', $parts[1])) {
        return null;
    }
    $payload = base64_decode(strtr($parts[0], '-_', '+/'), true);
    if ($payload === false || !hash_equals(hash_hmac('sha256', $payload, wp_salt('auth')), $parts[1]) ||
        !preg_match('/^(\d+):(\d+):(\d+):([a-f0-9]{64})$/D', $payload, $matches) || (int) $matches[3] < time()) {
        return null;
    }
    return ['edition' => (int) $matches[1], 'finalist' => (int) $matches[2], 'identity' => $matches[4]];
}

function vg_readers_choice_confirmation(string $token, string $fingerprint): ?array
{
    // Opening another verification link in a second tab replaces the shared cookie.
    return hash_equals(hash('sha256', $token), $fingerprint) ? vg_readers_choice_verify($token) : null;
}

function vg_readers_choice_record(array $vote): bool
{
    global $wpdb;
    $edition = $vote['edition'];
    if (!vg_readers_choice_open($edition) || !in_array($vote['finalist'], vg_readers_choice_finalists($edition), true)) {
        return false;
    }
    // A unique option_name makes the insert atomic across concurrent requests.
    $key = 'vg_rc_' . $edition . '_' . $vote['identity'];
    if (get_option($key, false) !== false) {
        return false;
    }
    // Concurrent retries can still hit the unique key. Do not print the database error.
    $previous = $wpdb->suppress_errors();
    try {
        return $wpdb->insert($wpdb->options, [
            'option_name' => $key,
            'option_value' => (string) $vote['finalist'],
            'autoload' => 'no',
        ], ['%s', '%s', '%s']) === 1;
    } finally {
        $wpdb->suppress_errors($previous);
    }
}

function vg_readers_choice_totals(int $edition): array
{
    global $wpdb;
    $prefix = $wpdb->esc_like('vg_rc_' . $edition . '_') . '%';
    $rows = $wpdb->get_results($wpdb->prepare("SELECT option_value, COUNT(*) AS votes FROM {$wpdb->options} WHERE option_name LIKE %s GROUP BY option_value", $prefix));
    $totals = [];
    foreach ($rows as $row) {
        $totals[(int) $row->option_value] = (int) $row->votes;
    }
    return $totals;
}

// LocalWP Mailpit only. Never route staged votes through WordPress or FluentSMTP.
function vg_readers_choice_mailpit(string $email, string $url): bool
{
    if (home_url() !== 'http://localhost:10039' || wp_get_environment_type() !== 'local'
        || !str_ends_with(strtolower($email), '.test')) {
        return false;
    }
    require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
    require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
    require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
    $mail = new \PHPMailer\PHPMailer\PHPMailer(false);
    $mail->isSMTP();
    $mail->Host = '127.0.0.1';
    $mail->Port = 10036;
    $mail->Timeout = 4;
    $mail->CharSet = 'UTF-8';
    $mail->setFrom('leserskeuse@voelgoed.test', 'Voelgoed');
    $mail->addAddress($email);
    $mail->Subject = 'Bevestig jou Leserskeuse-stem';
    $mail->Body = "Kies die skakel en bevestig jou stem binne een uur. Ignoreer die boodskap as jy nie gestem het nie.\n\n" . $url;
    return $mail->send();
}

add_action('template_redirect', static function () {
    if (!is_page() || wp_get_environment_type() !== 'local' || !function_exists('vg_programme_role')) {
        return;
    }
    $id = get_queried_object_id();
    if (!vg_readers_choice_edition($id)) {
        return;
    }
    nocache_headers();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['vg_rc_action'])) {
        return;
    }
    $action = sanitize_key(wp_unslash($_POST['vg_rc_action']));
    $nonce = sanitize_text_field(wp_unslash($_POST['vg_rc_nonce'] ?? ''));
    $status = 'invalid';
    if (wp_verify_nonce($nonce, 'vg_rc_' . $id) && vg_readers_choice_open($id)) {
        if ($action === 'request') {
            $email = sanitize_email(wp_unslash($_POST['vg_rc_email'] ?? ''));
            $finalist = absint($_POST['vg_rc_finalist'] ?? 0);
            if (is_email($email) && in_array($finalist, vg_readers_choice_finalists($id), true)) {
                $url = get_permalink($id) . '#vg_rc_verify=' . rawurlencode(vg_readers_choice_token($id, $finalist, $email));
                $status = vg_readers_choice_mailpit($email, $url) ? 'sent' : 'invalid';
            }
        } elseif ($action === 'exchange') {
            $token = sanitize_text_field(wp_unslash($_POST['vg_rc_token'] ?? ''));
            $vote = vg_readers_choice_verify($token);
            if ($vote && $vote['edition'] === $id && in_array($vote['finalist'], vg_readers_choice_finalists($id), true)) {
                setcookie('vg_rc_verify', $token, ['expires' => time() + HOUR_IN_SECONDS, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
                $status = 'confirm';
            }
        } elseif ($action === 'confirm') {
            $token = sanitize_text_field(wp_unslash($_COOKIE['vg_rc_verify'] ?? ''));
            $vote = vg_readers_choice_confirmation($token, sanitize_text_field(wp_unslash($_POST['vg_rc_choice'] ?? '')));
            if ($vote && $vote['edition'] === $id) {
                $status = vg_readers_choice_record($vote) ? 'voted' : 'invalid';
                setcookie('vg_rc_verify', '', ['expires' => time() - HOUR_IN_SECONDS, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
            }
        }
    }
    wp_safe_redirect(add_query_arg('vg_rc_status', $status, get_permalink($id)));
    exit;
});

add_shortcode('vg_readers_choice', static function () {
    $id = get_queried_object_id();
    if (!is_page() || !vg_readers_choice_edition($id)) {
        return '';
    }
    $finalists = vg_readers_choice_finalists($id);
    $status = sanitize_key(wp_unslash($_GET['vg_rc_status'] ?? ''));
    $messages = ['sent' => 'Maak die skakel in jou plaaslike toetsposbus oop om jou stem te bevestig.', 'voted' => 'Dankie, jou stem is aangeteken.', 'invalid' => 'Geen nuwe stem is aangeteken nie. Kyk of jy reeds gestem het of vra ’n nuwe skakel aan.'];
    ob_start();
    echo '<h2>Leserskeuse</h2><p>Een stem per bevestigde e-posadres vir hierdie uitgawe.</p>';
    // Fragments are not sent in HTTP requests. Exchange the link in a POST and clear it from history.
    echo '<script>(function(){const p=new URLSearchParams(location.hash.slice(1)),t=p.get("vg_rc_verify");if(!t)return;history.replaceState(null,"",location.pathname+location.search);const f=document.createElement("form");f.method="post";for(const [n,v] of Object.entries({vg_rc_action:"exchange",vg_rc_token:t,vg_rc_nonce:' . wp_json_encode(wp_create_nonce('vg_rc_' . $id)) . '})){const i=document.createElement("input");i.type="hidden";i.name=n;i.value=v;f.appendChild(i)}document.body.appendChild(f);f.submit()})();</script>';
    if (isset($messages[$status])) {
        echo '<p role="status">' . esc_html($messages[$status]) . '</p>';
    }
    if (!vg_readers_choice_open($id) || !$finalists) {
        echo '<p>Stemming is tans gesluit.</p>';
    } elseif ($status === 'confirm' && isset($_COOKIE['vg_rc_verify']) && ($vote = vg_readers_choice_verify(sanitize_text_field(wp_unslash($_COOKIE['vg_rc_verify'])))) && $vote['edition'] === $id && in_array($vote['finalist'], $finalists, true)) {
        echo '<form method="post"><p>Bevestig jou stem vir ' . esc_html(get_the_title($vote['finalist'])) . '.</p>';
        wp_nonce_field('vg_rc_' . $id, 'vg_rc_nonce');
        echo '<input type="hidden" name="vg_rc_choice" value="' . esc_attr(hash('sha256', wp_unslash($_COOKIE['vg_rc_verify']))) . '">';
        echo '<input type="hidden" name="vg_rc_action" value="confirm" ><button type="submit">Bevestig my stem</button></form>';
    } else {
        echo '<form method="post"><fieldset><legend>Kies jou gunsteling</legend>';
        foreach ($finalists as $finalist) {
            echo '<label><input type="radio" name="vg_rc_finalist" value="' . esc_attr((string) $finalist) . '" required> ' . esc_html(get_the_title($finalist)) . '</label>';
        }
        echo '</fieldset><label>Toetsadres (bv. leser@example.test) <input type="email" name="vg_rc_email" required autocomplete="off"></label>';
        wp_nonce_field('vg_rc_' . $id, 'vg_rc_nonce');
        echo '<input type="hidden" name="vg_rc_action" value="request"><button type="submit">Versoek verifikasie</button></form>';
    }
    if (get_field('programme_show_totals', $id) || current_user_can('edit_post', $id)) {
        $totals = vg_readers_choice_totals($id);
        echo get_field('programme_show_totals', $id) ? '<h3>Stemme</h3><ul>' : '<h3>Stemme (slegs vir redakteurs)</h3><ul>';
        foreach ($finalists as $finalist) {
            echo '<li>' . esc_html(get_the_title($finalist)) . ': ' . esc_html((string) ($totals[$finalist] ?? 0)) . '</li>';
        }
        echo '</ul>';
    }
    return ob_get_clean();
});
