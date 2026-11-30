<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/config/database.php';

$maximumAttemptsPerAccount = 10;
$accounts = $pdo->query(
    'SELECT id
     FROM users
     WHERE brick_id IS NULL
     ORDER BY id ASC'
)->fetchAll(PDO::FETCH_COLUMN);

$processed = 0;
$assigned = 0;
$skipped = 0;
$failed = 0;

$update = $pdo->prepare(
    'UPDATE users
     SET brick_id = :brick_id
     WHERE id = :id AND brick_id IS NULL'
);

foreach ($accounts as $accountId) {
    $processed++;
    $accountAssigned = false;

    for ($attempt = 0; $attempt < $maximumAttemptsPerAccount; $attempt++) {
        try {
            $brickId = 'BRK-' . strtoupper(bin2hex(random_bytes(6)));
            $update->execute([
                'brick_id' => $brickId,
                'id' => (int) $accountId,
            ]);

            if ($update->rowCount() === 1) {
                $assigned++;
                $accountAssigned = true;
            } else {
                // Another process may have assigned this account after selection.
                $skipped++;
                $accountAssigned = true;
            }

            break;
        } catch (PDOException $exception) {
            $driverError = (int) ($exception->errorInfo[1] ?? 0);
            if ($driverError === 1062) {
                // The unique Brick ID index rejected a collision; try another ID.
                continue;
            }

            error_log('BrickLab Brick ID backfill encountered a database error.');
            break;
        } catch (Throwable $exception) {
            error_log('BrickLab Brick ID backfill could not generate a secure ID.');
            break;
        }
    }

    if (!$accountAssigned) {
        $failed++;
        error_log('BrickLab Brick ID backfill could not assign an ID to an account.');
    }
}

fwrite(STDOUT, "Accounts processed: {$processed}\n");
fwrite(STDOUT, "Brick IDs assigned: {$assigned}\n");
fwrite(STDOUT, "Accounts already assigned or skipped: {$skipped}\n");
fwrite(STDOUT, "Failures: {$failed}\n");

exit($failed === 0 ? 0 : 1);
