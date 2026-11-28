<?php
declare(strict_types=1);
/**
 * Marks, grading and result calculation.
 *
 * - A mark row exists for every (registration, exam subject).
 * - entry_status: pending | scored | absent | not_taken
 * - Absent counts as zero marks but the subject maximum still counts in the total.
 * - Not-taken subjects are ignored entirely (optional subjects).
 * - Grades come from the exam's grading scale (grade_scales). Pass/fail uses exams.pass_percentage.
 */

function exam_scale(int $examId): array
{
    $rows = db_all('SELECT grade, min_percent, description FROM grade_scales WHERE exam_id = ? ORDER BY min_percent DESC', [$examId]);
    if (!$rows) {
        $rows = db_all('SELECT grade, min_percent, description FROM grade_scales WHERE exam_id IS NULL ORDER BY min_percent DESC');
    }
    return $rows;
}

function grade_for_pct(float $pct, array $scale): string
{
    foreach ($scale as $row) {
        if ($pct + 1e-9 >= (float)$row['min_percent']) { return $row['grade']; }
    }
    return $scale ? end($scale)['grade'] : '-';
}

/** Copy the default grading template into a new exam. */
function copy_default_scale(int $examId): void
{
    db_exec('INSERT INTO grade_scales (exam_id, grade, min_percent, description)
             SELECT ?, grade, min_percent, description FROM grade_scales WHERE exam_id IS NULL', [$examId]);
}

/** Create missing mark rows (pending) for every registration x exam subject of an exam. */
function ensure_marks_rows(int $examId): void
{
    db_exec('INSERT IGNORE INTO marks (registration_id, exam_subject_id)
             SELECT r.id, es.id FROM registrations r JOIN exam_subjects es ON es.exam_id = r.exam_id WHERE r.exam_id = ?', [$examId]);
}

/**
 * Set-based recalculation of totals, percentage, grade and PASS/FAIL.
 * Pass $regIds to limit to certain registrations; otherwise the whole exam is recomputed.
 */
function recompute_results(int $examId, ?array $regIds = null): void
{
    $exam = db_one('SELECT pass_percentage FROM exams WHERE id = ?', [$examId]);
    if (!$exam) { return; }
    $scale = exam_scale($examId);
    $case = 'CASE WHEN t.cnt = 0 THEN ' . db()->quote('-');
    foreach ($scale as $row) {
        $case .= ' WHEN t.pct >= ' . (float)$row['min_percent'] . ' THEN ' . db()->quote($row['grade']);
    }
    $case .= ' ELSE ' . db()->quote($scale ? end($scale)['grade'] : '-') . ' END';

    $filter = '';
    if ($regIds !== null) {
        if (!$regIds) { return; }
        $filter = ' AND r.id IN (' . implode(',', array_map('intval', $regIds)) . ')';
    }
    $sql = "INSERT INTO result_summaries (registration_id, total_obtained, total_max, percentage, grade, status, subjects_count, pending_count)
            SELECT t.rid, t.obt, t.mx, t.pct, $case,
                   IF(t.pend > 0 OR t.cnt = 0, 'INCOMPLETE', IF(t.pct >= ?, 'PASS', 'FAIL')), t.cnt, t.pend
              FROM (
                SELECT r.id AS rid,
                       COALESCE(SUM(CASE WHEN m.entry_status = 'scored' THEN m.marks_obtained END), 0) AS obt,
                       COALESCE(SUM(CASE WHEN m.entry_status IN ('scored','absent') THEN es.max_marks END), 0) AS mx,
                       ROUND(IF(COALESCE(SUM(CASE WHEN m.entry_status IN ('scored','absent') THEN es.max_marks END), 0) > 0,
                                100 * COALESCE(SUM(CASE WHEN m.entry_status = 'scored' THEN m.marks_obtained END), 0)
                                    / SUM(CASE WHEN m.entry_status IN ('scored','absent') THEN es.max_marks END), 0), 2) AS pct,
                       COALESCE(SUM(m.entry_status IN ('scored','absent')), 0) AS cnt,
                       COALESCE(SUM(m.entry_status = 'pending'), 0) AS pend
                  FROM registrations r
                  LEFT JOIN marks m ON m.registration_id = r.id
                  LEFT JOIN exam_subjects es ON es.id = m.exam_subject_id
                 WHERE r.exam_id = ? $filter
                 GROUP BY r.id
              ) t
            ON DUPLICATE KEY UPDATE total_obtained = VALUES(total_obtained), total_max = VALUES(total_max),
                percentage = VALUES(percentage), grade = VALUES(grade), status = VALUES(status),
                subjects_count = VALUES(subjects_count), pending_count = VALUES(pending_count)";
    db_exec($sql, [$exam['pass_percentage'], $examId]);
}

/**
 * Parse a mark cell. Returns [status, marks|null, error|null].
 * "" => pending, "A"/"ABS" => absent, "-"/"NA"/"X" => not taken, number 0..max => scored.
 */
function marks_parse(string $raw, float $max): array
{
    $raw = trim($raw);
    if ($raw === '') { return ['pending', null, null]; }
    $l = mb_strtolower($raw);
    if (in_array($l, ['a', 'abs', 'absent'], true)) { return ['absent', null, null]; }
    if (in_array($l, ['-', 'na', 'n/a', 'x', 'nt', 'not taken'], true)) { return ['not_taken', null, null]; }
    $n = str_replace(',', '.', $raw);
    if (!preg_match('/^\d{1,4}(\.\d{1,2})?$/', $n)) { return [null, null, "Invalid mark '$raw'"]; }
    $v = (float)$n;
    if ($v < 0 || $v > $max) { return [null, null, "Mark $raw is outside 0-" . fmt_num($max)]; }
    return ['scored', $v, null];
}

function mark_display(?string $status, $marks): string
{
    return match ($status) {
        'scored' => fmt_num($marks), 'absent' => 'ABS', 'not_taken' => '-', default => '',
    };
}

/**
 * Apply one mark change with full audit history. Caller must have verified scope and that the exam is unpublished.
 * Returns [changed(bool), error|null].
 */
function marks_apply(int $regId, int $esId, string $raw, string $source = 'manual', ?string $reason = null): array
{
    $es = db_one('SELECT id, exam_id, max_marks FROM exam_subjects WHERE id = ?', [$esId]);
    $reg = db_one('SELECT id, exam_id FROM registrations WHERE id = ?', [$regId]);
    if (!$es || !$reg || (int)$es['exam_id'] !== (int)$reg['exam_id']) { return [false, 'Invalid subject for this exam.']; }
    [$status, $marks, $err] = marks_parse($raw, (float)$es['max_marks']);
    if ($err) { return [false, $err]; }

    $old = db_one('SELECT marks_obtained, entry_status FROM marks WHERE registration_id = ? AND exam_subject_id = ?', [$regId, $esId]);
    $oldM = $old['marks_obtained'] ?? null; $oldS = $old['entry_status'] ?? null;
    $same = $old && $oldS === $status && ((float)$oldM === (float)$marks || ($oldM === null && $marks === null));
    if ($same) { return [false, null]; }

    $uid = $GLOBALS['CURRENT_USER']['id'] ?? null;
    db_exec(
        'INSERT INTO marks (registration_id, exam_subject_id, marks_obtained, entry_status, updated_by) VALUES (?,?,?,?,?)
         ON DUPLICATE KEY UPDATE marks_obtained = VALUES(marks_obtained), entry_status = VALUES(entry_status), updated_by = VALUES(updated_by)',
        [$regId, $esId, $marks, $status, $uid]
    );
    audit_mark($regId, $esId, $oldM === null ? null : (string)$oldM, $oldS, $marks === null ? null : (string)$marks, $status, $source, $reason);
    return [true, null];
}

function exam_label(array $e): string
{
    return $e['year'] . ' - ' . $e['session_name'];
}

function exams_list(bool $onlyPublished = false): array
{
    return db_all('SELECT e.*, y.year FROM exams e JOIN exam_years y ON y.id = e.exam_year_id'
        . ($onlyPublished ? ' WHERE e.is_published = 1' : '') . ' ORDER BY y.year DESC, e.id DESC');
}

function get_exam(int $id): ?array
{
    return db_one('SELECT e.*, y.year FROM exams e JOIN exam_years y ON y.id = e.exam_year_id WHERE e.id = ?', [$id]);
}
