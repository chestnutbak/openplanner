<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/orgs.php';

function expect(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$limits = ['total' => [1 => 2], 'teams' => [1 => [10 => 1]]];
$usage = ['total' => [1 => ['2030-01' => [100 => true, 101 => true]]],
    'teams' => [1 => [10 => ['2030-01' => [100 => true]]]]];
expect(!servingLimitConflicts($limits, $usage, 1, 10, '2030-01-01', 100), 'A second position in the same service must not add another service.');
expect(isset(servingLimitConflicts($limits, $usage, 1, 10, '2030-01-02', 102)['total']), 'A new service must respect the total limit.');
expect(isset(servingLimitConflicts($limits, $usage, 1, 10, '2030-01-02', 102)['team']), 'A new service must respect the team limit.');
expect(!servingLimitConflicts($limits, $usage, 1, 10, '2030-01-01', 100, true), 'Being exactly at a limit is not an existing conflict.');
$limits['total'][1] = 1;
expect(isset(servingLimitConflicts($limits, $usage, 1, 10, '2030-01-01', 100)['total']), 'Existing excess must prevent additional assignments.');
expect(servingLimitConflicts($limits, $usage, 1, 10, '2030-01-01', 100, true)['total'] === ['count' => 2, 'limit' => 1], 'Existing excess must report the count and limit.');
$limits['teams'][1][10] = 0;
expect(isset(servingLimitConflicts($limits, $usage, 1, 10, '2030-01-01', 100)['team']), 'Zero must prohibit scheduling even within the same service.');
expect(servingLimitConflicts($limits, $usage, 1, 10, null, 102) !== [], 'An undated service must not bypass a limit.');
expect(!servingLimitConflicts(['total' => [], 'teams' => []], $usage, 1, 10, null, 102), 'Undated services remain available without limits.');
echo "Serving limit conflict tests passed\n";
