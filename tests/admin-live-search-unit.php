<?php

declare(strict_types=1);

use App\Models\TaiKhoan;
use App\Services\AuthService;
use Core\{Application, HttpException, Router};

require dirname(__DIR__) . '/vendor/autoload.php';
$_ENV['APP_BASE_PATH'] = '';

// Fixture đọc danh sách qua route thật, chỉ dùng SQLite trong bộ nhớ.
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE bo_mon (ma_bo_mon INTEGER PRIMARY KEY, ten_bo_mon TEXT, mo_ta TEXT, trang_thai TEXT);
    CREATE TABLE loai_san (ma_loai_san INTEGER PRIMARY KEY, ma_bo_mon INTEGER);
    INSERT INTO bo_mon VALUES (1, 'Cầu lông <A>', '', 'HOAT_DONG'),
        (2, 'Cầu lông B', '', 'HOAT_DONG'), (3, 'Cầu lông C', '', 'NGUNG'), (4, 'Bóng rổ', '', 'HOAT_DONG')");

$accounts = new class extends TaiKhoan {
    public string $role = 'QUAN_TRI_TAP_DOAN';
    public function __construct() {}
    public function identity(int $id): ?array
    {
        return ['ten_dang_nhap' => 'fixture', 'ten_vai_tro' => $this->role, 'trang_thai' => 'HOAT_DONG',
            'ma_khach_hang' => 1, 'trang_thai_khach' => 'HOAT_DONG'];
    }
};
$app = new Application($pdo);
(new ReflectionProperty(Application::class, 'auth'))->setValue($app, new AuthService($accounts));
$router = new Router();
require dirname(__DIR__) . '/routes/catalog.php';

$_SESSION = ['account_id' => 1, 'authenticated_at' => time(), 'last_active_at' => time(), 'catalog_notice' => 'Thông báo đang chờ'];
$request = static function (array $query, bool $fragment = true, string $path = '/admin/bo-mon') use ($router): array {
    $_GET = ['route' => $path] + $query;
    if ($fragment) $_SERVER['HTTP_X_ADMIN_LIST_FRAGMENT'] = '1';
    else unset($_SERVER['HTTP_X_ADMIN_LIST_FRAGMENT']);
    http_response_code(200);
    ob_start();
    try {
        $router->dispatch('GET', $path);
        return [http_response_code(), ob_get_contents()];
    } catch (HttpException $error) {
        return [$error->status, $error->getMessage()];
    } finally {
        ob_end_clean();
    }
};
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};

$query = ['q' => 'Cầu lông', 'trang_thai' => 'HOAT_DONG', 'sort' => 'name_desc', 'per_page' => '20'];
[$status, $html] = $request($query + ['page' => '9']);
$check($status === 200 && !str_contains($html, '<!doctype') && !str_contains($html, 'admin-panels.js'), 'AJAX returns a list fragment for a clamped page');
$check(str_contains($html, 'data-list-search-region="total">2</strong>'), 'COUNT uses server-side filters');
$check(str_contains($html, 'Cầu lông &lt;A&gt;') && !str_contains($html, 'Cầu lông <A>'), 'Record names are escaped');
$check(strpos($html, '>Cầu lông B</th>') < strpos($html, '>Cầu lông &lt;A&gt;</th>')
    && !str_contains($html, '>Cầu lông C</th>'), 'Filter and sort applied before rendering rows');
$check(!str_contains($html, 'data-form-modal-title') && isset($_SESSION['catalog_notice']), 'Fragment keeps dialogs and pending flash outside response');
$check(!str_contains($html, 'list-action--view') && str_contains($html, 'list-action--edit')
    && str_contains($html, 'list-action--delete'), 'Sport rows expose edit and delete only');
$check($request(['id' => '1'], false, '/admin/bo-mon/show')[0] === 404, 'Retired detail route returns 404 even when the record exists');

$document = new DOMDocument();
@$document->loadHTML('<?xml encoding="UTF-8">' . $html);
$xpath = new DOMXPath($document);
$create = $xpath->evaluate('string(//*[@data-list-search-link="create"]/@href)');
parse_str((string) parse_url($create, PHP_URL_QUERY), $params);
parse_str((string) parse_url($params['return_to'] ?? '', PHP_URL_QUERY), $back);
$check($back === ['route' => '/admin/bo-mon'] + $query, 'Create link keeps the applied list context and clamped page');
$check($xpath->evaluate('string(//*[@data-list-search-context]//input[@name="q"]/@value)') === 'Cầu lông', 'Drawer receives the applied keyword');
$check($request(['q' => ['invalid']])[0] === 422, 'Invalid search parameter rejected');

[$status, $full] = $request($query, false);
$check($status === 200 && str_contains($full, '<!doctype html>') && str_contains($full, 'Tìm kiếm</button>')
    && str_contains($full, 'Thông báo đang chờ'), 'GET fallback and flash use the same list');
[$status, $empty] = $request(['q' => 'Không có']);
$check($status === 200 && str_contains($empty, 'data-list-search-region="total">0</strong>'), 'Empty results remain a valid fragment');
$accounts->role = 'KHACH_HANG';
unset($_SESSION['auth_scope']);
$check($request($query)[0] === 403, 'Fragment uses the original role middleware');

echo "PASS: $checks Admin Live Search assertions (SQLite in memory).\n";
