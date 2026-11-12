<?php

function updateManagedUserAccount(
    mysqli $connection,
    int $userId,
    string $firstName,
    string $lastName,
    string $email,
    string $phone,
    string $role
): int {
    $firstName = trim($firstName);
    $lastName = trim($lastName);
    $email = trim($email);
    $role = normalizeUserRole($role);

    if ($userId < 1 || $firstName === '' || $lastName === ''
        || !in_array($role, ['admin', 'director', 'head', 'clerk'], true)) {
        return 101;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 102;
    }

    $accountStmt = $connection->prepare('SELECT 1 FROM users WHERE user_id = ?');
    if (!$accountStmt) {
        return 500;
    }
    $accountStmt->bind_param('i', $userId);
    if (!$accountStmt->execute()) {
        $accountStmt->close();
        return 500;
    }
    $accountExists = $accountStmt->get_result()->num_rows > 0;
    $accountStmt->close();
    if (!$accountExists) {
        return 104;
    }

    $emailStmt = $connection->prepare(
        'SELECT 1 FROM users WHERE email = ? AND user_id <> ? LIMIT 1'
    );
    if (!$emailStmt) {
        return 500;
    }
    $emailStmt->bind_param('si', $email, $userId);
    if (!$emailStmt->execute()) {
        $emailStmt->close();
        return 500;
    }
    $emailExists = $emailStmt->get_result()->num_rows > 0;
    $emailStmt->close();
    if ($emailExists) {
        return 103;
    }

    $infoStmt = $connection->prepare('SELECT 1 FROM users_info WHERE user_id = ?');
    if (!$infoStmt) {
        return 500;
    }
    $infoStmt->bind_param('i', $userId);
    if (!$infoStmt->execute()) {
        $infoStmt->close();
        return 500;
    }
    $infoExists = $infoStmt->get_result()->num_rows > 0;
    $infoStmt->close();
    if (!$infoExists) {
        return 500;
    }

    if (!$connection->begin_transaction()) {
        return 500;
    }

    $userStmt = $connection->prepare('UPDATE users SET email = ?, role = ? WHERE user_id = ?');
    if (!$userStmt) {
        $connection->rollback();
        return 500;
    }
    $userStmt->bind_param('ssi', $email, $role, $userId);
    $userUpdated = $userStmt->execute();
    $userStmt->close();
    if (!$userUpdated) {
        $connection->rollback();
        return 500;
    }

    $infoStmt = $connection->prepare(
        'UPDATE users_info SET last_name = ?, first_name = ?, phone = ? WHERE user_id = ?'
    );
    if (!$infoStmt) {
        $connection->rollback();
        return 500;
    }
    $infoStmt->bind_param('sssi', $lastName, $firstName, $phone, $userId);
    $infoUpdated = $infoStmt->execute();
    $infoStmt->close();
    if (!$infoUpdated || !$connection->commit()) {
        $connection->rollback();
        return 500;
    }

    return 200;
}
