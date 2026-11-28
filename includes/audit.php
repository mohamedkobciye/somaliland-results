<?php
declare(strict_types=1);

/** General audit trail entry (logins, publishing, imports, user changes...). */
function audit(string $action, ?string $entity = null, $entityId = null, ?string $details = null): void
{
    try {
        $u = $GLOBALS['CURRENT_USER'] ?? null;
        db_exec(
            'INSERT INTO audit_logs (user_id, username, action, entity, entity_id, details, ip_address) VALUES (?,?,?,?,?,?,?)',
            [$u['id'] ?? null, $u['username'] ?? null, $action, $entity, $entityId === null ? null : (string)$entityId,
             $details === null ? null : mb_substr($details, 0, 4000), client_ip()]
        );
    } catch (Throwable $ex) {
        error_log('audit failed: ' . $ex->getMessage());
    }
}

/** Mark-level audit: records old and new value of every mark change. */
function audit_mark(int $regId, int $esId, ?string $oldMarks, ?string $oldStatus, ?string $newMarks, string $newStatus, string $source, ?string $reason): void
{
    $u = $GLOBALS['CURRENT_USER'] ?? null;
    db_exec(
        'INSERT INTO mark_audit (registration_id, exam_subject_id, old_marks, old_status, new_marks, new_status, source, reason, user_id, username, ip_address)
         VALUES (?,?,?,?,?,?,?,?,?,?,?)',
        [$regId, $esId, $oldMarks, $oldStatus, $newMarks, $newStatus, $source, $reason, $u['id'] ?? null, $u['username'] ?? null, client_ip()]
    );
}
