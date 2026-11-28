<?php

use App\Services\BudgetTracker;

test('level budget', function (int $budget, int $spent, string $expected) {
    expect((new BudgetTracker)->level($budget, $spent))->toBe($expected);
})->with([
    'aman' => [100, 79, 'ok'],
    'batas peringatan' => [100, 80, 'warning'],
    'tepat budget' => [100, 100, 'warning'],
    'lewat' => [100, 101, 'over'],
    'belum belanja' => [100, 0, 'ok'],
]);