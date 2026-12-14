<?php

namespace App\Controllers\admin;

use Core\View;

// Dùng cùng view và route đã kiểm tra quyền cho trang đầy đủ và fragment.
trait AdminListPanels
{
    private function wantsListFragment(): bool
    {
        return ($_SERVER['HTTP_X_ADMIN_LIST_FRAGMENT'] ?? '') === '1';
    }

    private function wantsFormFragment(): bool
    {
        return ($_SERVER['HTTP_X_ADMIN_FORM_FRAGMENT'] ?? '') === '1';
    }

    private function renderPanel(string $view, array $data, int $status = 200, ?string $page = null): void
    {
        $page ??= basename($view);
        $list = $page === 'index' && $this->wantsListFragment();
        $form = in_array($page, ['form', 'delete'], true) && $this->wantsFormFragment();
        if (!$list && !$form) {
            $this->render($view, $data, $status);
            return;
        }

        http_response_code($status);
        header('Cache-Control: no-store');
        header('Content-Type: text/html; charset=UTF-8');
        header($list ? 'X-Admin-List-Fragment: 1' : 'X-Admin-Form-Fragment: 1');
        if ($list) $data['filters']['page'] = $data['page'];
        View::render($view, $data + ['listFragment' => $list, 'formFragment' => $form], true);
    }

    private function returnAfterPanelSave(string $listPath): void
    {
        if ($this->wantsFormFragment()) {
            header('Cache-Control: no-store');
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['redirect' => admin_context_url($listPath)], JSON_THROW_ON_ERROR);
            return;
        }
        admin_list_redirect($listPath);
    }
}
