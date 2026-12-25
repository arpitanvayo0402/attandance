<?php
/**
 * Attendance business rules — the single source of truth.
 * Every status shown anywhere (pages, reports, exports) is calculated here on the server.
 *
 * Rules:
 *  - Check-in after the cutoff (default 14:00)  -> Half Day
 *  - Check-out before the cutoff                -> Half Day
 *  - Otherwise                                  -> Present (full day)
 *  - Sunday                                     -> Weekly Off (never Absent / Half Day, no check-in)
 *  - Date in `holidays` table                   -> Holiday (no check-in)
 *  - Approved leave covering a working day      -> Approved Leave
 *  - Past working day with no record or leave   -> Absent
 */

/** Display metadata per status code: [short letter, label, colour key] */
const ATT_CODES = [
    'present'    => ['P',  'Present',        'success'],
    'half_day'   => ['H',  'Half Day',       'warning'],
    'absent'     => ['A',  'Absent',         'danger'],
    'on_leave'   => ['L',  'Approved Leave', 'info'],
    'weekly_off' => ['W',  'Weekly Off',     'neutral'],
    'holiday'    => ['HO', 'Holiday',        'purple'],
    'not_marked' => ['•',  'Not marked yet', 'pending'],
    'future'     => ['',   'Upcoming',       'blank'],
    'not_joined' => ['',   'Before joining', 'blank'],
];

function att_setting(PDO $pdo, string $key, string $default): string {
    static $cache = [];
    if (!array_key_exists($key, $cache)) {
        try {
            $q = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key=?");
            $q->execute([$key]);
            $v = $q->fetchColumn();
            $cache[$key] = ($v === false || $v === null || $v === '') ? $default : (string)$v;
        } catch (PDOException $e) { $cache[$key] = $default; }
    }
    return $cache[$key];
}

/** Half-day cutoff as HH:MM:SS */
function att_cutoff(PDO $pdo): string {
    $c = att_setting($pdo, 'half_day_cutoff', '14:00:00');
    return preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $c) ? substr($c . ':00', 0, 8) : '14:00:00';
}

/** Calculate status from actual timestamps. Never trust a status sent by the client. */
function att_compute_status(PDO $pdo, ?string $checkIn, ?string $checkOut): string {
    if (!$checkIn) return 'absent';
    $cut = att_cutoff($pdo);
    if (date('H:i:s', strtotime($checkIn)) > $cut) return 'half_day';
    if ($checkOut && date('H:i:s', strtotime($checkOut)) < $cut) return 'half_day';
    return 'present';
}

function att_is_sunday(string $date): bool { return date('w', strtotime($date)) === '0'; }

/** Holidays between two dates: ['Y-m-d' => name] */
function att_holidays(PDO $pdo, string $from, string $to): array {
    try {
        $q = $pdo->prepare("SELECT holiday_date,name FROM holidays WHERE holiday_date BETWEEN ? AND ? ORDER BY holiday_date");
        $q->execute([$from, $to]);
        return $q->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (PDOException $e) { return []; } // table not migrated yet
}

/** Why a date is not a working day ('weekly_off' | 'holiday'), or null if it is one. */
function att_non_working_reason(PDO $pdo, string $date): ?array {
    if (att_is_sunday($date)) return ['weekly_off', 'Weekly Off (Sunday)'];
    $h = att_holidays($pdo, $date, $date);
    if ($h) return ['holiday', 'Holiday: ' . reset($h)];
    return null;
}

function att_label(string $code): string { return ATT_CODES[$code][1] ?? ucwords(str_replace('_', ' ', $code)); }

function att_badge(string $code): string {
    $c = ATT_CODES[$code] ?? ['', att_label($code), 'neutral'];
    return '<span class="pill pill-' . e($c[2] === 'pending' || $c[2] === 'blank' ? 'neutral' : $c[2]) . '">' . e($c[1]) . '</span>';
}

/** Normalise legacy stored statuses ('late') into reporting codes. */
function att_record_code(array $r): string {
    return match ($r['status']) { 'half_day' => 'half_day', 'absent' => 'absent', 'on_leave' => 'on_leave', default => 'present' };
}

/**
 * Build the monthly register.
 * Returns ['first','last','days','dates'=>[date=>meta], 'holidays'=>[date=>name], 'employees'=>[...]]
 * Each employee: id,name,email,status,joined, cells[date]=['code','in','out'], summary[...]
 * Counts only include days up to today; future days are shown but never counted.
 */
function att_month_register(PDO $pdo, int $year, int $month, ?int $employeeId = null): array {
    $first = sprintf('%04d-%02d-01', $year, $month);
    $nDays = (int)date('t', strtotime($first));
    $last  = sprintf('%04d-%02d-%02d', $year, $month, $nDays);
    $today = date('Y-m-d');
    $holidays = att_holidays($pdo, $first, $last);

    $dates = [];
    for ($d = 1; $d <= $nDays; $d++) {
        $ds = sprintf('%04d-%02d-%02d', $year, $month, $d);
        $dates[$ds] = ['d' => $d, 'dow' => date('D', strtotime($ds)), 'sunday' => att_is_sunday($ds), 'holiday' => $holidays[$ds] ?? null];
    }

    // Employees: active ones, plus inactive ones who have records this month
    $sql = "SELECT id,name,email,avatar_path,status,DATE(created_at) joined FROM users
            WHERE role='employee' AND (status='active' OR id IN (SELECT user_id FROM attendance WHERE attendance_date BETWEEN ? AND ?))";
    $args = [$first, $last];
    if ($employeeId) { $sql .= " AND id=?"; $args[] = $employeeId; }
    $q = $pdo->prepare($sql . " ORDER BY name"); $q->execute($args);
    $employees = $q->fetchAll();

    $q = $pdo->prepare("SELECT user_id,attendance_date,check_in,check_out,status FROM attendance WHERE attendance_date BETWEEN ? AND ?");
    $q->execute([$first, $last]);
    $att = [];
    foreach ($q as $r) $att[(int)$r['user_id']][$r['attendance_date']] = $r;

    $q = $pdo->prepare("SELECT user_id,start_date,end_date FROM leave_requests WHERE status='approved' AND start_date<=? AND end_date>=?");
    $q->execute([$last, $first]);
    $leave = [];
    foreach ($q as $r) {
        $s = max($r['start_date'], $first); $e = min($r['end_date'], $last);
        for ($t = strtotime($s); $t <= strtotime($e); $t += 86400) $leave[(int)$r['user_id']][date('Y-m-d', $t)] = true;
    }

    foreach ($employees as &$emp) {
        $uid = (int)$emp['id'];
        $sum = ['working' => 0, 'present' => 0, 'half_day' => 0, 'absent' => 0, 'on_leave' => 0, 'weekly_off' => 0, 'holiday' => 0];
        $cells = [];
        foreach ($dates as $ds => $meta) {
            $rec = $att[$uid][$ds] ?? null;
            if ($ds < $emp['joined'] && !$rec)  $code = 'not_joined';
            elseif ($meta['sunday'])            $code = 'weekly_off';
            elseif ($meta['holiday'])           $code = 'holiday';
            elseif ($ds > $today)               $code = !empty($leave[$uid][$ds]) ? 'on_leave' : 'future';
            elseif ($rec)                       $code = att_record_code($rec);
            elseif (!empty($leave[$uid][$ds]))  $code = 'on_leave';
            elseif ($ds === $today)             $code = 'not_marked';
            else                                $code = 'absent';

            $cells[$ds] = ['code' => $code, 'in' => $rec['check_in'] ?? null, 'out' => $rec['check_out'] ?? null];

            if ($ds > $today || $code === 'not_joined') continue; // only count elapsed, applicable days
            if ($code === 'weekly_off' || $code === 'holiday') { $sum[$code]++; continue; }
            if ($code === 'not_marked') continue; // today, still open — not yet a working-day result
            $sum['working']++;
            $sum[$code]++;
        }
        $sum['attendance_days'] = $sum['present'] + 0.5 * $sum['half_day'];
        $sum['percent'] = $sum['working'] > 0 ? round($sum['attendance_days'] / $sum['working'] * 100) : 0;
        $emp['cells'] = $cells;
        $emp['summary'] = $sum;
    }
    unset($emp);

    return ['first' => $first, 'last' => $last, 'days' => $nDays, 'dates' => $dates, 'holidays' => $holidays, 'employees' => $employees];
}

/** Format half-day aware numbers: 3, 3.5 */
function att_num(float|int $n): string { return rtrim(rtrim(number_format((float)$n, 1, '.', ''), '0'), '.'); }

/** Render a month calendar for one employee row from att_month_register(). */
function att_calendar(array $reg, array $emp): string {
    $firstDow = (int)date('N', strtotime($reg['first'])); // 1=Mon..7=Sun
    $h = '<div class="att-cal"><div class="att-cal-head">';
    foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $w) $h .= '<div>' . $w . '</div>';
    $h .= '</div><div class="att-cal-grid">';
    for ($i = 1; $i < $firstDow; $i++) $h .= '<div class="att-day empty"></div>';
    $today = date('Y-m-d');
    foreach ($emp['cells'] as $ds => $c) {
        $meta = $reg['dates'][$ds];
        $label = $c['code'] === 'holiday' ? ($meta['holiday'] ?? 'Holiday') : att_label($c['code']);
        $h .= '<div class="att-day s-' . e($c['code']) . ($ds === $today ? ' today' : '') . '">';
        $h .= '<span class="att-day-num">' . $meta['d'] . '</span>';
        if (!in_array($c['code'], ['future', 'not_joined'], true)) $h .= '<span class="att-day-tag">' . e($label) . '</span>';
        if ($c['in']) $h .= '<span class="att-day-time"><i class="bi bi-box-arrow-in-right"></i>' . e(date('h:i A', strtotime($c['in']))) . '</span>';
        if ($c['out']) $h .= '<span class="att-day-time"><i class="bi bi-box-arrow-left"></i>' . e(date('h:i A', strtotime($c['out']))) . '</span>';
        elseif ($c['in'] && $ds < $today) $h .= '<span class="att-day-time text-danger"><i class="bi bi-exclamation-circle"></i>No check-out</span>';
        $h .= '</div>';
    }
    return $h . '</div></div>';
}

/** Colour legend */
function att_legend(): string {
    $h = '<div class="att-legend">';
    foreach (['present','half_day','absent','on_leave','weekly_off','holiday','not_marked'] as $k)
        $h .= '<span><i class="att-sw s-' . $k . '">' . e(ATT_CODES[$k][0]) . '</i>' . e(ATT_CODES[$k][1]) . '</span>';
    return $h . '</div>';
}
