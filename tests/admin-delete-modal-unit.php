<?php

declare(strict_types=1);

use App\Models\TaiKhoan;
use App\Services\AuthService;
use Core\{Application, HttpException, Router};

require dirname(__DIR__) . '/vendor/autoload.php';
$_ENV['APP_BASE_PATH'] = '';

// Chỉ dùng SQLite :memory:. Cú pháp khóa MySQL được bỏ trong fixture này.
$pdo = new class('sqlite::memory:', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]) extends PDO {
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(preg_replace('/\s+FOR UPDATE\b/i', '', $query), $options);
    }
};
$pdo->exec(<<<'SQL'
    PRAGMA foreign_keys = ON;
    CREATE TABLE bo_mon (ma_bo_mon INTEGER PRIMARY KEY, ten_bo_mon TEXT, trang_thai TEXT, mo_ta TEXT);
    CREATE TABLE loai_san (ma_loai_san INTEGER PRIMARY KEY, ma_bo_mon INTEGER REFERENCES bo_mon, trang_thai TEXT);
    CREATE TABLE san (ma_loai_san INTEGER, trang_thai TEXT);
    CREATE TABLE bang_gia (ma_loai_san INTEGER, trang_thai TEXT);
    INSERT INTO bo_mon VALUES (1,'Sport <1>','HOAT_DONG',''), (2,'Sport 2','HOAT_DONG',''),
        (3,'Sport 3','HOAT_DONG',''), (4,'Sport 4','HOAT_DONG','');
    INSERT INTO loai_san VALUES (1,2,'HOAT_DONG'), (2,3,'NGUNG');
    SQL);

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

$listPath = '/admin/bo-mon';
$path = $listPath . '/delete';
$context = url($listPath) . '&q=Sport&trang_thai=HOAT_DONG&sort=name_desc&per_page=20';
$_SESSION = ['_csrf' => 'fixture', 'account_id' => 1, 'authenticated_at' => time(), 'last_active_at' => time()];
$request = static function (string $method, array $query, array $body = [], bool $fragment = true)
    use ($router, $path, $context): array {
    $_GET = $query + ['route' => $path, 'return_to' => $context];
    $_POST = $body;
    if ($fragment) $_SERVER['HTTP_X_ADMIN_FORM_FRAGMENT'] = '1';
    else unset($_SERVER['HTTP_X_ADMIN_FORM_FRAGMENT']);
    http_response_code(200);
    ob_start();
    try {
        $router->dispatch($method, $path);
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
$count = static fn(): int => (int) $pdo->query('SELECT COUNT(*) FROM bo_mon')->fetchColumn();

[$status, $html] = $request('GET', ['id' => '1']);
$check($status === 200 && str_contains($html, 'Sport &lt;1&gt;') && !str_contains($html, 'Sport <1>'), 'Confirmation escapes the record name');
$check(str_contains($html, 'name="id" value="1"') && str_contains($html, 'name="_token" value="fixture"'), 'Confirmation uses the selected ID and server CSRF token');
$check(str_contains($html, 'method="post"') && $count() === 4, 'GET only prepares POST');
[$status, $full] = $request('GET', ['id' => '1'], fragment: false);
$check($status === 200 && str_contains($full, '<!doctype html>') && str_contains($full, 'method="post"'), 'No-JavaScript fallback');

foreach (['2', '3'] as $id) {
    [$status, $html] = $request('GET', ['id' => $id]);
    $check($status === 200 && str_contains($html, 'data-delete-blocked') && str_contains($html, '1 loại sân tham chiếu')
        && !str_contains($html, '<form'), 'Active and stopped court types both block confirmation');
}
$check($request('POST', [], ['id' => '1', '_token' => 'bad'])[0] === 403 && $count() === 4, 'Invalid CSRF rejected');
$check($request('GET', ['id' => ['1']])[0] === 404, 'Invalid ID rejected');

$accounts->role = 'KHACH_HANG';
unset($_SESSION['auth_scope']);
$check($request('POST', [], ['id' => '1', '_token' => 'fixture'])[0] === 403 && $count() === 4, 'Wrong role cannot delete with a valid token');
$accounts->role = 'QUAN_TRI_TAP_DOAN';
unset($_SESSION['auth_scope']);

$pdo->exec("INSERT INTO loai_san VALUES (3,1,'NGUNG')");
[$status, $html] = $request('POST', [], ['id' => '1', '_token' => 'fixture']);
$check($status === 409 && str_contains($html, 'data-delete-blocked') && !str_contains($html, '<form') && $count() === 4,
    'POST rechecks references added after confirmation, with a blocked fragment');
$check(!isset($_SESSION['catalog_notice']), 'Conflict does not report success');

[$status, $json] = $request('POST', [], ['id' => '4', '_token' => 'fixture']);
$check($status === 200 && $count() === 3 && ($_SESSION['catalog_notice'] ?? '') === 'Đã xóa bộ môn.', 'Allowed deletion reports success once');
parse_str((string) parse_url(json_decode($json, true, 512, JSON_THROW_ON_ERROR)['redirect'], PHP_URL_QUERY), $query);
$check($query === ['route' => $listPath, 'q' => 'Sport', 'trang_thai' => 'HOAT_DONG', 'sort' => 'name_desc', 'per_page' => '20'], 'Redirect preserves list context');
$check($request('POST', [], ['id' => '4', '_token' => 'fixture'])[0] === 404 && $count() === 3, 'Repeated POST does not delete a second record');

echo "PASS: $checks Admin Delete Modal assertions (SQLite in memory).\n";
