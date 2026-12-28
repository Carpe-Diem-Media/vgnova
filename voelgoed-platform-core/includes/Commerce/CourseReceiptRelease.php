<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce;

use Throwable;

require_once __DIR__ . '/CoursePaidEvidence.php';
require_once __DIR__ . '/CourseReceiptGuard.php';

/** Called only under the order lease, after activation and lesson access proof. */
final class CourseReceiptRelease
{
    public static function send(int $orderId, int $learner, string $reference): bool
    {
        $callbackFilter = null;
        $mailFilter = null;
        $mailerFilter = null;
        try {
            $order = PaystackAttempt::locked($orderId);
            $paid = CoursePaidEvidence::qualify($orderId, $learner, $reference);
            $record = PaystackAttempt::read($order);
            $lines = $record['snapshot']['lines'] ?? [];
            $courses = $paid['course_lines'];
            $activations = $record['course_activations'] ?? [];
            PaystackAttempt::require($lines !== [] && count($lines) === count($courses)
                && !array_diff_key($lines, $courses) && !array_diff_key($courses, $lines)
                && !array_key_exists('course_receipt', $record));
            foreach ($courses as $id => $_) {
                PaystackAttempt::require(($activations[$id]['verified'] ?? false) === true);
            }
            $user = get_userdata($learner);
            $address = $user->user_email ?? null;
            PaystackAttempt::require(is_string($address) && is_email($address)
                && $address === $order->get_billing_email('edit'));
            $emails = WC()->mailer()->get_emails();
            $key = $order->has_status('completed') ? 'WC_Email_Customer_Completed_Order' : 'WC_Email_Customer_Processing_Order';
            $email = $emails[$key] ?? null;
            PaystackAttempt::require($email instanceof \WC_Email && $email->enabled === 'yes');
            $email = clone $email;
            $claim = PaystackAttempt::claimCourseReceipt($orderId, $learner, $reference);
            $sent = false;
            $attempted = false;
            $mailFilter = static function ($result, $args) use ($address) {
                return $result === null && is_array($args) && self::safeMail($args['to'] ?? null, $args['headers'] ?? null,
                    $args['attachments'] ?? null, $address) && empty($args['embeds']) ? null : false;
            };
            $vetoed = false;
            $mailerFilter = static function ($mailer) use ($address, &$vetoed) {
                $to = $mailer->getToAddresses();
                $safe = count($to) === 1 && ($to[0][0] ?? null) === $address
                    && $mailer->getCcAddresses() === [] && $mailer->getBccAddresses() === []
                    && $mailer->getAttachments() === [];
                foreach ($mailer->getCustomHeaders() as $header) {
                    $safe = $safe && !in_array(strtolower((string) ($header[0] ?? '')), ['to', 'cc', 'bcc', 'content-disposition'], true);
                }
                if (!$safe) {
                    // Some transports report success even with an empty envelope.
                    $vetoed = true;
                    $mailer->clearAllRecipients();
                }
            };
            $callbackFilter = static function ($callback, $candidate) use ($email, &$attempted, &$sent, &$vetoed, $address, $orderId, $learner, $reference, $paid, $activations, $claim, &$mailFilter, &$mailerFilter) {
                if ($candidate !== $email) {
                    return $callback;
                }
                if ($callback !== 'wp_mail') {
                    return static fn() => false;
                }
                return static function (...$args) use (&$attempted, &$sent, &$vetoed, $address, $orderId, $learner, $reference, $paid, $activations, $claim, &$mailFilter, &$mailerFilter) {
                    try {
                        PaystackAttempt::require(!$attempted);
                        $attempted = true;
                        $order = PaystackAttempt::locked($orderId);
                        $record = PaystackAttempt::read($order);
                        $user = get_userdata($learner);
                        PaystackAttempt::require(CoursePaidEvidence::qualify($orderId, $learner, $reference) === $paid
                            && ($record['course_activations'] ?? null) === $activations
                            && ($record['course_receipt'] ?? null) === ['reference' => $reference, 'claim' => $claim, 'state' => 'claimed']
                            && ($user->user_email ?? null) === $address && $order->get_billing_email('edit') === $address);
                        PaystackAttempt::require(count($args) === 5 && self::safeMail($args[0], $args[3], $args[4], $address));
                        if (defined('VGPC_PAID_COURSE_FULFILMENT') && VGPC_PAID_COURSE_FULFILMENT === true) {
                            CourseRefundLock::check($orderId);
                        }
                        add_filter('pre_wp_mail', $mailFilter, PHP_INT_MAX, 2);
                        add_action('phpmailer_init', $mailerFilter, PHP_INT_MAX, 1);
                        try {
                            $sent = wp_mail(...$args) === true && !$vetoed;
                            return $sent;
                        } finally {
                            remove_filter('pre_wp_mail', $mailFilter, PHP_INT_MAX);
                            remove_action('phpmailer_init', $mailerFilter, PHP_INT_MAX);
                        }
                    } catch (Throwable) {
                        // WC_Email removes its global sender filters only after the callback returns.
                        return false;
                    }
                };
            };
            add_filter('woocommerce_mail_callback', $callbackFilter, PHP_INT_MAX, 2);
            CourseReceiptGuard::release($email, $orderId, static fn() => $email->trigger($orderId, $order));
            PaystackAttempt::require($sent);
            PaystackAttempt::acceptCourseReceipt($orderId, $learner, $reference, $claim);
            return true;
        } catch (Throwable) {
            // Once claimed, an ambiguous transport outcome is never retried here.
            return false;
        } finally {
            if ($callbackFilter !== null) {
                remove_filter('woocommerce_mail_callback', $callbackFilter, PHP_INT_MAX);
            }
        }
    }

    private static function safeMail($to, $headers, $attachments, string $address): bool
    {
        if ($to !== $address || !is_array($attachments) || $attachments !== [] || (!is_string($headers) && !is_array($headers))) {
            return false;
        }
        $headers = is_array($headers) ? implode("\n", $headers) : $headers;
        return !preg_match('/(?:^|[\r\n])\s*(?:to|cc|bcc|content-disposition)\s*:/i', $headers);
    }
}
