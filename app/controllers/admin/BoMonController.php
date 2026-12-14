<?php

namespace App\Controllers\admin;

use App\Models\BoMon;
use App\Services\BoMonService;
use App\Services\AdminListService;
use App\Services\ValidationException;
use Core\Application;
use Core\Controller;
use Core\HttpException;

final class BoMonController extends Controller
{
    private Application $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    public function index(): void
    {
        $filters = AdminListService::filters($_GET, [], [
            'trang_thai' => ['HOAT_DONG', 'NGUNG'], 'sort' => array_keys(BoMon::SORTS),
        ]);
        if ($filters['sort'] === '') $filters['sort'] = 'default';
        $model = new BoMon($this->app->pdo());
        $result = $model->page($filters);
        if (($_SERVER['HTTP_X_ADMIN_LIST_FRAGMENT'] ?? '') === '1') {
            header('Cache-Control: no-store');
            header('Content-Type: text/html; charset=UTF-8');
            header('X-Admin-List-Fragment: 1');
            $filters['page'] = $result['page'];
            extract($result, EXTR_SKIP);
            $listFragment = true;
            require dirname(__DIR__, 2) . '/views/admin/bo-mon/index.php';
            return;
        }
        if ($result['page'] !== $filters['page']) admin_list_redirect('/admin/bo-mon', array_replace($filters, ['page' => $result['page']]));
        $notice = $_SESSION['catalog_notice'] ?? null;
        unset($_SESSION['catalog_notice']);
        $this->render('admin/bo-mon/index', $result + [
            'title' => 'Quản lý bộ môn', 'filters' => $filters, 'notice' => $notice,
            'statistics' => $model->statistics(),
        ]);
    }

    public function create(): void
    {
        $this->form([], []);
    }

    public function edit(): void
    {
        $this->form($this->record($this->id($_GET['id'] ?? null)), []);
    }

    public function store(): void
    {
        $this->persist(null);
    }

    public function update(): void
    {
        $this->persist($this->id($_POST['id'] ?? null));
    }

    private function persist(?int $id): void
    {
        $item = $id === null ? [] : $this->record($id);
        try {
            (new BoMonService($this->app->pdo()))->save($_POST, $id);
            $this->returnToList('Đã lưu bộ môn.');
        } catch (ValidationException $e) {
            $old = [];
            foreach (['ten_bo_mon', 'mo_ta', 'trang_thai'] as $field) {
                $value = $_POST[$field] ?? '';
                $old[$field] = is_string($value) ? mb_substr($value, 0, 1000, 'UTF-8') : '';
            }
            $this->form($item, $e->errors, $old, 422);
        }
    }

    private function form(array $item, array $errors, ?array $old = null, int $status = 200): void
    {
        $data = [
            'title' => ($item ? 'Chỉnh sửa' : 'Thêm') . ' bộ môn', 'item' => $item,
            'old' => $old ?? $item, 'errors' => $errors,
        ];
        if ($this->wantsFormFragment()) {
            http_response_code($status);
            header('Cache-Control: no-store');
            header('Content-Type: text/html; charset=UTF-8');
            header('X-Admin-Form-Fragment: 1');
            extract($data, EXTR_SKIP);
            $formFragment = true;
            require dirname(__DIR__, 2) . '/views/admin/bo-mon/form.php';
            return;
        }
        $this->render('admin/bo-mon/form', $data, $status);
    }

    private function wantsFormFragment(): bool
    {
        return ($_SERVER['HTTP_X_ADMIN_FORM_FRAGMENT'] ?? '') === '1';
    }

    private function returnToList(string $notice): void
    {
        $_SESSION['catalog_notice'] = $notice;
        if ($this->wantsFormFragment()) {
            header('Cache-Control: no-store');
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['redirect' => admin_context_url('/admin/bo-mon')], JSON_THROW_ON_ERROR);
            return;
        }
        admin_list_redirect('/admin/bo-mon');
    }

    public function confirmDelete(): void
    {
        $this->deletion($this->record($this->id($_GET['id'] ?? null)));
    }

    public function destroy(): void
    {
        $id = $this->id($_POST['id'] ?? null);
        $item = $this->record($id);
        try {
            (new BoMonService($this->app->pdo()))->delete($id);
            $this->returnToList('Đã xóa bộ môn.');
        } catch (HttpException $e) {
            if ($e->status !== 409) {
                throw $e;
            }
            $this->deletion($item, $e->getMessage(), 409);
        }
    }

    private function deletion(array $item, ?string $formError = null, int $status = 200): void
    {
        $data = [
            'title' => 'Xác nhận xóa bộ môn', 'item' => $item, 'formError' => $formError,
            'related' => (new BoMon($this->app->pdo()))->related((int) $item['ma_bo_mon']),
        ];
        if ($this->wantsFormFragment()) {
            http_response_code($status);
            header('Cache-Control: no-store');
            header('Content-Type: text/html; charset=UTF-8');
            header('X-Admin-Form-Fragment: 1');
            extract($data, EXTR_SKIP);
            $formFragment = true;
            require dirname(__DIR__, 2) . '/views/admin/bo-mon/delete.php';
            return;
        }
        $this->render('admin/bo-mon/delete', $data, $status);
    }

    private function record(int $id): array
    {
        $item = (new BoMon($this->app->pdo()))->find($id);
        if (!$item) {
            throw new HttpException(404, 'Không tìm thấy bộ môn.');
        }
        return $item;
    }

    private function id($value): int
    {
        if (!is_string($value) || !preg_match('/\A[1-9][0-9]*\z/', $value)
            || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]) === false) {
            throw new HttpException(404, 'Không tìm thấy bộ môn.');
        }
        return (int) $value;
    }
}

