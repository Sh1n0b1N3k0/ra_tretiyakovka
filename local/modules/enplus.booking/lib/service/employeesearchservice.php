<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Service;

use Bitrix\Main\UserTable;

final class EmployeeSearchService
{
    public function search(string $query): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 2) {
            return ['items' => []];
        }

        $rows = UserTable::getList([
            'filter' => ['=ACTIVE' => 'Y'],
            'select' => [
                'ID',
                'NAME',
                'SECOND_NAME',
                'LAST_NAME',
                'EMAIL',
                'LOGIN',
                'WORK_COMPANY',
                'WORK_POSITION',
            ],
            'order' => ['LAST_NAME' => 'ASC', 'NAME' => 'ASC', 'ID' => 'ASC'],
            'limit' => 500,
        ])->fetchAll();

        $needle = mb_strtolower($query);
        $items = [];
        foreach ($rows as $row) {
            $name = trim(implode(' ', array_filter([
                trim((string)($row['NAME'] ?? '')),
                trim((string)($row['SECOND_NAME'] ?? '')),
                trim((string)($row['LAST_NAME'] ?? '')),
            ])));
            $email = trim((string)($row['EMAIL'] ?? ''));
            $department = trim(implode(' · ', array_filter([
                trim((string)($row['WORK_COMPANY'] ?? '')),
                trim((string)($row['WORK_POSITION'] ?? '')),
            ])));
            $haystack = mb_strtolower(implode(' ', [
                $name,
                $email,
                (string)($row['LOGIN'] ?? ''),
                $department,
            ]));
            if (!str_contains($haystack, $needle)) {
                continue;
            }

            $items[] = [
                'id' => (int)$row['ID'],
                'name' => $name,
                'email' => $email,
                'department' => $department,
                'label' => $name . ($email !== '' ? ' (' . $email . ')' : ''),
            ];
        }

        usort($items, static function (array $left, array $right): int {
            return [$left['name'], $left['id']] <=> [$right['name'], $right['id']];
        });

        return ['items' => array_slice($items, 0, 10)];
    }
}
