<?php
declare(strict_types=1);

// CLI has no HTTP request body. Give only the forked vendor handler a synthetic php://input.
final class WebhookInput {
    public $context;
    private int $offset = 0;
    public function stream_open($path, $mode, $options, &$opened): bool { return $path === 'php://input'; }
    public function stream_stat(): array { return []; }
    public function stream_eof(): bool { return $this->offset >= strlen($GLOBALS['fixture_webhook_body']); }
    public function stream_read(int $count): string {
        $part = substr($GLOBALS['fixture_webhook_body'], $this->offset, $count);
        $this->offset += strlen($part);
        return $part;
    }
}

function installedWebhook(string $ref): void {
    signedWebhook($ref);
    $pid = pcntl_fork();
    check($pid >= 0, 'Webhook subprocess');
    if (!$pid) {
        stream_wrapper_unregister('php');
        stream_wrapper_register('php', WebhookInput::class);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] = $GLOBALS['fixture_webhook_signature'];
        $GLOBALS['nativeWebhook'] = true;
        // The vendor exits after payment. Demand positive evidence even on exit(0).
        register_shutdown_function(static function () use ($ref) {
            if ($GLOBALS['paidActions'] !== [[(int) $ref, $ref]] || wc_get_order((int) $ref)->paid !== 1) exit(1);
        });
        $GLOBALS['gateway']->process_webhooks();
        exit(2);
    }
    pcntl_waitpid($pid, $status);
    check(pcntl_wifexited($status) && pcntl_wexitstatus($status) === 0, 'Installed signed webhook paid dispatch');
}
