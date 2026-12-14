<?php

namespace App\Models;

use PDO;

final class AdminList
{
    public static function catalogOrder(array $filters, string $id, string $name, ?string $price = null): string
    {
        return match ($filters['sort'] ?? '') {
            'name_asc' => "$name ASC, $id DESC",
            'name_desc' => "$name DESC, $id DESC",
            'price_asc' => $price === null ? "$id DESC" : "$price ASC, $id DESC",
            'price_desc' => $price === null ? "$id DESC" : "$price DESC, $id DESC",
            default => "$id DESC",
        };
    }
    // SQL identifiers, scope conditions and ordering come from models, never request input.
    public static function page(PDO $pdo, string $from, string $columns, string $id, array $fields, array $filters,
        array $where = [], array $params = [], ?string $order = null): array
    {
        foreach ($fields as $field => $column) {
            if ($filters[$field] === '' || $filters[$field] === []) {
                continue;
            }
            if ($field === 'q') {
                $search = [];
                foreach ((array) $column as $index => $searchColumn) {
                    $key = is_array($column) ? 'keyword' . $index : 'keyword';
                    $search[] = "$searchColumn LIKE :$key ESCAPE '!'";
                    $params[$key] = '%' . strtr($filters[$field], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
                }
                $where[] = count($search) > 1 ? '(' . implode(' OR ', $search) . ')' : $search[0];
            } elseif (is_array($filters[$field])) {
                $placeholders = [];
                foreach (array_values($filters[$field]) as $index => $value) {
                    $key = $field . '_' . $index;
                    $placeholders[] = ':' . $key;
                    $params[$key] = $value;
                }
                $where[] = "$column IN (" . implode(', ', $placeholders) . ')';
            } else {
                $where[] = "$column = :$field";
                $params[$field] = $filters[$field];
            }
        }
        $sql = $from . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
        $stmt = $pdo->prepare('SELECT COUNT(*)' . $sql);
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();
        $pages = max(1, (int) ceil($total / $filters['per_page']));
        $page = min($filters['page'], $pages);
        $order ??= "$id DESC";
        $stmt = $pdo->prepare("SELECT $columns$sql ORDER BY $order LIMIT :limit OFFSET :offset");
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->bindValue(':limit', $filters['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', ($page - 1) * $filters['per_page'], PDO::PARAM_INT);
        $stmt->execute();
        return ['items' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    // Các biểu thức SQL do model cung cấp. Biên chỉ phụ thuộc phạm vi quyền.
    public static function amountBounds(PDO $pdo, string $from, string $amount, array $scope): array
    {
        $where = [];
        $params = [];
        foreach (['company' => 'cs.ma_cong_ty', 'facility' => 'cs.ma_co_so'] as $key => $column) {
            if ($scope[$key] === null) continue;
            $where[] = "$column = :$key";
            $params[$key] = $scope[$key];
        }
        $sql = "SELECT MIN($amount) AS min, MAX($amount) AS max" . $from
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}
