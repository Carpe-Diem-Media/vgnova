<?php
declare(strict_types=1);

define('WP_CLI', true);

final class WP_CLI
{
    public static array $result = [];

    public static function error(string $message): never
    {
        throw new RuntimeException($message);
    }

    public static function line(string $text): void
    {
        self::$result = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
    }
}

function home_url(): string { return $GLOBALS['site']; }
function get_current_user_id(): int { return $GLOBALS['user']; }
function wp_json_encode(array $data): string { return json_encode($data, JSON_THROW_ON_ERROR); }
function get_option(string $key): string { return 'no'; }
function get_posts(array $args): array { return [1, 2, 3]; }

function rest_get_server(): object
{
    return new class {
        public function get_routes(): array
        {
            return [
                '/vg-reader/v1/library' => [['methods' => ['GET' => true]]],
                '/jwt-auth/v1/token' => [['methods' => ['POST' => true]]],
                '/iqonic-api/api/v1/woocommerce/get-customer-orders' => [['methods' => ['POST' => true]]],
                '/iqonic-api/api/v1/woocommerce/get-book-downloads' => [
                    ['methods' => ['GET' => true]], ['methods' => ['POST' => true]],
                ],
            ];
        }
    };
}

function wc_get_product(int $id): object
{
    return new class($id) {
        public function __construct(private int $id) {}
        public function is_downloadable(): bool { return $this->id !== 1; }
        public function get_downloads(string $context): array { return $this->id === 2 ? [] : ['synthetic']; }
    };
}

$script = __DIR__ . '/../../runtime-tools/vgn64-reader.php';
foreach ([['https://example.test', 0], ['http://localhost:10039', 42]] as [$site, $user]) {
    try {
        require $script;
    } catch (RuntimeException $error) {
        if ($error->getMessage() === 'Expected anonymous LocalWP with WooCommerce.') {
            continue;
        }
        throw $error;
    }
    throw new RuntimeException('Expected the inventory to reject this context.');
}

$user = 0;
require $script;
if (array_values(WP_CLI::$result['registered_routes']) !== [false, true, true, false, false, true]
    || WP_CLI::$result['catalogue'] !== ['catalogue_rows' => 3, 'downloadable' => 2, 'downloadable_with_files' => 1]
) {
    throw new RuntimeException('Check route methods and distinguish downloadable flags from attached files.');
}
echo "VGN-64 reader inventory tests passed\n";
