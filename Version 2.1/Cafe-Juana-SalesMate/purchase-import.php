<?php
declare(strict_types=1);

/**
 * Secure, normalized POS receipt import for Cafe Juana.
 * IMPORTANT: This is NOT Loyverse's native API/webhook payload.
 * Your trusted Loyverse integration must convert incoming receipts to the
 * documented JSON and use the configured PURCHASE_IMPORT_TOKEN.
 * Stamps are supplied by that trusted integration according to your loyalty
 * rules; no stamp-awarding rate is assumed here.
 */
header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('Asia/Manila');
header('Cache-Control: no-store');

function sendJson(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    sendJson(405, ['ok' => false, 'error' => 'Only POST requests are allowed.']);
}

$secret = getenv('PURCHASE_IMPORT_TOKEN');
if ($secret === false || strlen($secret) < 24) {
    sendJson(503, ['ok' => false, 'error' => 'Receipt importing is not configured on this server.']);
}
$header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
if (!is_string($header) || !preg_match('/^Bearer\s+(.+)$/i', $header, $match)
    || !hash_equals($secret, trim($match[1]))) {
    sendJson(401, ['ok' => false, 'error' => 'Unauthorized.']);
}

if (stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== 0) {
    sendJson(415, ['ok' => false, 'error' => 'Expected Content-Type: application/json.']);
}
$raw = file_get_contents('php://input', false, null, 0, 65537);
if ($raw === false || strlen($raw) > 65536) {
    sendJson(413, ['ok' => false, 'error' => 'Payload must be 64 KiB or smaller.']);
}
$data = json_decode($raw, true);
if (!is_array($data)) {
    sendJson(400, ['ok' => false, 'error' => 'Invalid JSON body.']);
}

function fieldText(array $data, string $key, int $maxLength, bool $required): string
{
    $value = $data[$key] ?? '';
    if (!is_string($value)) {
        sendJson(422, ['ok' => false, 'error' => $key . ' must be a string.']);
    }
    $value = trim($value);
    if (($required && $value === '') || strlen($value) > $maxLength) {
        sendJson(422, ['ok' => false, 'error' => 'Invalid ' . $key . '.']);
    }
    return $value;
}

function recordEvent(PDO $db, int $purchaseId, string $type, string $description): void
{
    $stmt = $db->prepare('INSERT INTO purchase_transaction_events (purchase_id, event_type, description) VALUES (?, ?, ?)');
    $stmt->execute([$purchaseId, $type, $description]);
}

function recordException(PDO $db, int $purchaseId, string $code, string $message): void
{
    $stmt = $db->prepare("SELECT id FROM purchase_exceptions
        WHERE purchase_id = ? AND exception_code = ? AND status = 'open'
        ORDER BY id DESC LIMIT 1 FOR UPDATE");
    $stmt->execute([$purchaseId, $code]);
    $old = $stmt->fetchColumn();
    if ($old !== false) {
        $update = $db->prepare('UPDATE purchase_exceptions SET occurrences = occurrences + 1,
          last_seen_at = NOW(), message = ? WHERE id = ?');
        $update->execute([$message, $old]);
    } else {
        $create = $db->prepare('INSERT INTO purchase_exceptions
          (purchase_id, exception_code, message) VALUES (?, ?, ?)');
        $create->execute([$purchaseId, $code, $message]);
    }
    recordEvent($db, $purchaseId, 'exception_detected', $code . ': ' . $message);
}

$externalId = fieldText($data, 'external_id', 128, true);
$receiptNumber = fieldText($data, 'receipt_number', 80, true);
$loyaltyId = fieldText($data, 'customer_loyalty_id', 20, false);
$currency = strtoupper(fieldText($data, 'currency', 3, true));
if (!preg_match('/^[A-Z]{3}$/', $currency)) {
    sendJson(422, ['ok' => false, 'error' => 'Currency must have three letters (e.g., PHP).']);
}
$purchaseStatus = fieldText($data, 'purchase_status', 16, true);
if (!in_array($purchaseStatus, ['pending', 'completed', 'refunded', 'voided'], true)) {
    sendJson(422, ['ok' => false, 'error' => 'Unsupported purchase_status.']);
}
$amount = $data['amount_total'] ?? null;
if ((!is_int($amount) && !is_float($amount) && !is_string($amount)) || !is_numeric($amount)
    || (float) $amount < 0 || (float) $amount > 9999999999.99) {
    sendJson(422, ['ok' => false, 'error' => 'Invalid amount_total.']);
}
$amountText = number_format((float) $amount, 2, '.', '');
$stamps = $data['stamps_to_credit'] ?? null;
if (!is_int($stamps) || $stamps < 0 || $stamps > 10000) {
    sendJson(422, ['ok' => false, 'error' => 'stamps_to_credit must be an integer from 0 to 10000.']);
}
$inputCustomerId = $data['customer_id'] ?? null;
if ($inputCustomerId !== null && (!is_int($inputCustomerId) || $inputCustomerId <= 0)) {
    sendJson(422, ['ok' => false, 'error' => 'customer_id must be a positive integer.']);
}
$purchaseDate = fieldText($data, 'purchased_at', 64, true);
try {
    $parsed = new DateTimeImmutable($purchaseDate);
    $localDate = $parsed->setTimezone(new DateTimeZone('Asia/Manila'))->format('Y-m-d H:i:s');
} catch (Throwable $err) {
    sendJson(422, ['ok' => false, 'error' => 'Invalid purchased_at. Use an ISO 8601 timestamp with timezone.']);
}

try {
    $host = getenv('DB_HOST') ?: 'localhost';
    $port = getenv('DB_PORT') ?: '3306';
    $name = getenv('DB_NAME') ?: 'cafe_juana';
    $user = getenv('DB_USER') ?: 'root';
    $pass = getenv('DB_PASS');
    if ($pass === false) $pass = getenv('DB_PASSWORD');
    if ($pass === false) $pass = '';
    $db = new PDO('mysql:host=' . $host . ';port=' . $port . ';dbname=' . $name . ';charset=utf8mb4',
        $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    $db->exec("SET time_zone = '+08:00'");

    $db->beginTransaction();

    // Immutable external receipt ID protects against repeated imports.
    $create = $db->prepare("INSERT INTO purchase_transactions
        (external_id, receipt_number, amount_total, currency, purchased_at, source)
        VALUES (?, ?, ?, ?, ?, 'loyverse')
        ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)");
    $create->execute([$externalId, $receiptNumber, $amountText, $currency, $localDate]);
    $isNew = $create->rowCount() === 1;
    $id = (int) $db->lastInsertId();
    $tx = $db->prepare('SELECT * FROM purchase_transactions WHERE id = ? FOR UPDATE');
    $tx->execute([$id]);
    $old = $tx->fetch();
    if (!$old) throw new RuntimeException('Receipt row could not be locked.');
    if ($isNew) recordEvent($db, $id, 'receipt_imported', 'First import of receipt ' . $receiptNumber . '.');

    // A purchase row is always locked before reading/crediting or refunding stamps.
    $customer = null;
    $customerId = null;
    if ($inputCustomerId !== null) {
        $getCustomer = $db->prepare('SELECT id, loyalty_id, status, stamp_count FROM customers WHERE id = ? FOR UPDATE');
        $getCustomer->execute([$inputCustomerId]);
        $customer = $getCustomer->fetch() ?: null;
    } elseif ($loyaltyId !== '') {
        $getCustomer = $db->prepare('SELECT id, loyalty_id, status, stamp_count FROM customers WHERE loyalty_id = ? FOR UPDATE');
        $getCustomer->execute([$loyaltyId]);
        $customer = $getCustomer->fetch() ?: null;
    } elseif ($old['customer_id'] !== null) {
        $getCustomer = $db->prepare('SELECT id, loyalty_id, status, stamp_count FROM customers WHERE id = ? FOR UPDATE');
        $getCustomer->execute([(int) $old['customer_id']]);
        $customer = $getCustomer->fetch() ?: null;
    }
    if ($customer) {
        $customerId = (int) $customer['id'];
    }

    $errors = [];
    if ($inputCustomerId !== null && $loyaltyId !== '' && $customer && $customer['loyalty_id'] !== $loyaltyId) {
        $errors['CUSTOMER_ID_MISMATCH'] = 'Customer ID does not match the supplied loyalty ID.';
    }
    if ($old['customer_id'] !== null && $customerId !== null
        && (int) $old['customer_id'] !== $customerId && (int) $old['stamps_credited'] > 0) {
        $errors['CUSTOMER_CHANGED'] = 'A previously credited purchase cannot be assigned to a different customer automatically.';
    }
    if ($old['purchase_status'] === 'refunded' || $old['purchase_status'] === 'voided') {
        if ($purchaseStatus === 'completed') {
            $errors['INVALID_REOPEN'] = 'A refunded/voided purchase cannot be credited again automatically.';
        }
    }
    if ($old['purchase_status'] === 'completed' && $purchaseStatus === 'pending') {
        $errors['STATUS_REGRESSION'] = 'An already completed purchase cannot return to pending automatically.';
    }

    $currentStamps = (int) $old['stamps_credited'];
    $finalPurchaseStatus = $purchaseStatus;
    if (isset($errors['INVALID_REOPEN']) || isset($errors['STATUS_REGRESSION'])) {
        $finalPurchaseStatus = (string) $old['purchase_status'];
    }
    if (isset($errors['CUSTOMER_CHANGED']) || isset($errors['CUSTOMER_ID_MISMATCH'])) {
        $customerId = $old['customer_id'] !== null ? (int) $old['customer_id'] : null;
    }

    if (!$errors && $purchaseStatus === 'completed' && $stamps > 0) {
        $credited = $db->prepare("SELECT stamps_delta FROM purchase_stamp_ledger
            WHERE purchase_id = ? AND entry_type = 'credit'");
        $credited->execute([$id]);
        $previousCredit = $credited->fetchColumn();
        if ($previousCredit !== false && (int) $previousCredit !== $stamps) {
            $errors['STAMP_COST_MISMATCH'] = 'An existing receipt has a different stamp credit amount; review it before changing the award.';
        } elseif ($previousCredit === false) {
            if (!$customer) {
                $errors['CUSTOMER_NOT_FOUND'] = 'The receipt customer could not be found in the customers table.';
            } elseif ($customer['status'] !== 'active') {
                $errors['INACTIVE_CUSTOMER'] = 'Cannot award stamps to an inactive customer.';
            } else {
                // With the supplied stamp-count migration, this supports balances > 10.
                $updateBalance = $db->prepare("UPDATE customers SET stamp_count = stamp_count + ?
                    WHERE id = ? AND status = 'active'");
                $updateBalance->execute([$stamps, (int) $customer['id']]);
                if ($updateBalance->rowCount() !== 1) {
                    throw new RuntimeException('Customer balance update failed.');
                }
                $credit = $db->prepare("INSERT INTO purchase_stamp_ledger
                    (purchase_id, customer_id, entry_type, stamps_delta, note)
                    VALUES (?, ?, 'credit', ?, 'Completed POS purchase')");
                $credit->execute([$id, (int) $customer['id'], $stamps]);
                $currentStamps = $stamps;
                recordEvent($db, $id, 'stamps_credited', (string) $stamps . ' stamps credited to customer #' . $customer['id'] . '.');
            }
        }
    }

    if (!$errors && $purchaseStatus === 'completed' && $stamps === 0 && $currentStamps > 0) {
        $errors['STAMP_COST_MISMATCH'] = 'Receipt previously credited stamps but now requests zero.';
    }

    if (!$errors && in_array($purchaseStatus, ['refunded', 'voided'], true) && $currentStamps > 0) {
        // A refund requires both a negative ledger row and a corresponding
        // customer balance reduction. Never allow the balance below zero.
        $originalId = $old['customer_id'] !== null ? (int) $old['customer_id'] : $customerId;
        if ($originalId === null) {
            $errors['REFUND_CUSTOMER_MISSING'] = 'The original credited customer is missing.';
        } else {
            $getOriginal = $db->prepare('SELECT id, stamp_count FROM customers WHERE id = ? FOR UPDATE');
            $getOriginal->execute([$originalId]);
            $original = $getOriginal->fetch();
            if (!$original) {
                $errors['REFUND_CUSTOMER_MISSING'] = 'The original credited customer no longer exists.';
            } elseif ((int) $original['stamp_count'] < $currentStamps) {
                $errors['REFUND_INSUFFICIENT_STAMPS'] = 'Customer balance is too low to reverse this purchase; manual reconciliation is required.';
            } else {
                $debit = $db->prepare('UPDATE customers SET stamp_count = stamp_count - ? WHERE id = ? AND stamp_count >= ?');
                $debit->execute([$currentStamps, $originalId, $currentStamps]);
                if ($debit->rowCount() !== 1) throw new RuntimeException('Refund balance update failed.');
                $reverse = $db->prepare("INSERT INTO purchase_stamp_ledger
                    (purchase_id, customer_id, entry_type, stamps_delta, note)
                    VALUES (?, ?, 'reversal', ?, 'POS purchase refunded or voided')");
                $reverse->execute([$id, $originalId, -$currentStamps]);
                recordEvent($db, $id, 'stamps_reversed', (string) $currentStamps . ' stamps reversed following a ' . $purchaseStatus . ' receipt.');
                $currentStamps = 0;
            }
        }
    }

    // Prevent an existing credit from silently changing to an unrelated customer.
    if ($currentStamps > 0 && $old['customer_id'] !== null) {
        $customerId = (int) $old['customer_id'];
    }
    $syncState = $errors ? 'exception' : ($purchaseStatus === 'pending' ? 'pending' : 'synced');
    $updateReceipt = $db->prepare('UPDATE purchase_transactions
        SET receipt_number = ?, customer_id = ?, amount_total = ?, currency = ?, purchased_at = ?,
            purchase_status = ?, sync_status = ?, stamps_credited = ?, last_synced_at = NOW()
        WHERE id = ?');
    $updateReceipt->execute([
        $receiptNumber, $customerId, $amountText, $currency, $localDate,
        $finalPurchaseStatus, $syncState, $currentStamps, $id,
    ]);

    if ($errors) {
        foreach ($errors as $code => $message) {
            recordException($db, $id, $code, $message);
        }
    } else {
        $resolve = $db->prepare("UPDATE purchase_exceptions SET status = 'resolved', resolved_at = NOW()
            WHERE purchase_id = ? AND status = 'open'");
        $resolve->execute([$id]);
        if ($resolve->rowCount() > 0) {
            recordEvent($db, $id, 'exceptions_resolved', 'Previously open import exceptions were resolved.');
        }
    }
    if ($old['purchase_status'] !== $finalPurchaseStatus || $old['sync_status'] !== $syncState
        || $old['customer_id'] != $customerId || $old['receipt_number'] !== $receiptNumber
        || (float) $old['amount_total'] !== (float) $amountText) {
        recordEvent($db, $id, 'receipt_updated', 'Receipt imported: purchase status ' . $finalPurchaseStatus . ', sync status ' . $syncState . '.');
    }
    $db->commit();
    sendJson($errors ? 202 : 200, [
        'ok' => !$errors,
        'purchase_id' => $id,
        'external_id' => $externalId,
        'purchase_status' => $finalPurchaseStatus,
        'sync_status' => $syncState,
        'stamps_credited' => $currentStamps,
        'errors' => array_keys($errors),
    ]);
} catch (Throwable $e) {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    error_log('Cafe Juana purchase-import: ' . $e->getMessage());
    sendJson(500, ['ok' => false, 'error' => 'Import failed. Check the server log, database migration and schema.']);
}
