<?php
// Helper jadwal tetap lab (lab tidak bisa digunakan pada waktu tertentu).

function labDayName(int $dow): string {
    $map = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
    return $map[$dow] ?? '-';
}

function labEnsureFixedScheduleTable(mysqli $conn): void {
    $conn->query("
        CREATE TABLE IF NOT EXISTS lab_fixed_schedules (
            id INT AUTO_INCREMENT PRIMARY KEY,
            lab_id INT NOT NULL,
            day_of_week TINYINT NOT NULL DEFAULT 1,
            start_time TIME NOT NULL,
            end_time TIME NOT NULL,
            repeat_unit ENUM('week','month','once') NOT NULL DEFAULT 'week',
            repeat_interval INT NOT NULL DEFAULT 1,
            start_date DATE NOT NULL,
            end_date DATE NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            note VARCHAR(255) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX (lab_id),
            INDEX (day_of_week),
            INDEX (is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // Migrasi: dukung repeat_unit = 'once' pada tabel yang sudah ada.
    $col = $conn->query("SHOW COLUMNS FROM lab_fixed_schedules LIKE 'repeat_unit'");
    $colInfo = $col ? $col->fetch_assoc() : null;
    $colType = strtolower((string) ($colInfo["Type"] ?? ""));
    if ($colInfo && strpos($colType, "'once'") === false) {
        $conn->query("ALTER TABLE lab_fixed_schedules MODIFY COLUMN repeat_unit ENUM('week','month','once') NOT NULL DEFAULT 'week'");
    }
}

function labScheduleMatchesDate(array $sch, string $date): bool {
    if (empty($sch['is_active'])) return false;
    $d = DateTime::createFromFormat('Y-m-d', $date);
    $anchor = DateTime::createFromFormat('Y-m-d', (string) ($sch['start_date'] ?? ''));
    if (!$d || !$anchor) return false;
    $d->setTime(0, 0, 0);
    $anchor->setTime(0, 0, 0);
    if ($d < $anchor) return false;
    if (!empty($sch['end_date'])) {
        $end = DateTime::createFromFormat('Y-m-d', (string) $sch['end_date']);
        if ($end) {
            $end->setTime(0, 0, 0);
            if ($d > $end) return false;
        }
    }
    $interval = max(1, (int) ($sch['repeat_interval'] ?? 1));
    $unit = (string) ($sch['repeat_unit'] ?? 'week');
    $dayOfWeek = (int) ($sch['day_of_week'] ?? 0); // 1=Senin..7=Minggu (ISO-8601)
    $phpDow = (int) $d->format('N');
    if ($phpDow !== $dayOfWeek) return false;

    // Anchor efektif: tanggal pertama pada/ setelah start_date yang jatuh pada hari pilihan.
    // Dengan begitu admin bebas mengisi "Berlaku Mulai" di hari apa pun.
    $effAnchor = clone $anchor;
    $shift = ((int) $anchor->format('N') - $dayOfWeek + 7) % 7;
    if ($shift > 0) {
        $effAnchor->modify("+{$shift} days");
    }

    if ($unit === 'once') {
        // Hanya sekali: berlaku tepat pada tanggal anchor (hari pertama yang cocok pada/ setelah start_date).
        return $d->format('Y-m-d') === $effAnchor->format('Y-m-d');
    }

    if ($unit === 'month') {
        // Bulanan: selisih bulan kelipatan interval dan "minggu ke-N pada bulan" sama dengan anchor
        // (mis. Senin pertama tiap bulan).
        $monthDiff = ((int) $d->format('Y') - (int) $effAnchor->format('Y')) * 12 + ((int) $d->format('n') - (int) $effAnchor->format('n'));
        if ($monthDiff < 0 || ($monthDiff % $interval) !== 0) return false;
        $weekIndex = static function (DateTime $dt): int {
            return (int) ceil(((int) $dt->format('j')) / 7);
        };
        return $weekIndex($d) === $weekIndex($effAnchor);
    }

    // Mingguan: setiap N minggu pada hari yang dipilih, dihitung dari anchor efektif.
    $diffDays = (int) $effAnchor->diff($d)->days;
    return ($diffDays % (7 * $interval)) === 0;
}

/**
 * @return array<int, array{start:string,end:string,day:string,note:string}>
 */
function labGetFixedScheduleConflicts(mysqli $conn, int $labId, string $date, string $startTime, string $endTime): array {
    $conflicts = [];
    $chk = $conn->query("SHOW TABLES LIKE 'lab_fixed_schedules'");
    if (!$chk || $chk->num_rows === 0) return $conflicts;
    $st = $conn->prepare("SELECT * FROM lab_fixed_schedules WHERE lab_id = ? AND is_active = 1");
    if (!$st) return $conflicts;
    $st->bind_param('i', $labId);
    $st->execute();
    $res = $st->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        if (!labScheduleMatchesDate($row, $date)) continue;
        $s1 = substr((string) $row['start_time'], 0, 5);
        $e1 = substr((string) $row['end_time'], 0, 5);
        $s2 = substr($startTime, 0, 5);
        $e2 = substr($endTime, 0, 5);
        // overlap: start < other_end AND end > other_start
        if ($s2 < $e1 && $e2 > $s1) {
            $conflicts[] = [
                'start' => $s1,
                'end' => $e1,
                'day' => labDayName((int) $row['day_of_week']),
                'note' => (string) ($row['note'] ?? ''),
            ];
        }
    }
    $st->close();
    return $conflicts;
}

/** Alias untuk kompatibilitas. */
function labIsScheduleConflict(mysqli $conn, int $labId, string $date, string $startTime, string $endTime): array {
    return labGetFixedScheduleConflicts($conn, $labId, $date, $startTime, $endTime);
}

/** Cek dua rentang jam saling bertumpang tindih (format HH:MM / HH:MM:SS). */
function labTimesOverlap(string $aStart, string $aEnd, string $bStart, string $bEnd): bool {
    $a1 = substr($aStart, 0, 5);
    $a2 = substr($aEnd, 0, 5);
    $b1 = substr($bStart, 0, 5);
    $b2 = substr($bEnd, 0, 5);
    return ($a1 < $b2 && $a2 > $b1);
}

/**
 * Cari jadwal tetap yang bentrok (lab + hari sama, jam bertumpang tindih).
 * Dipakai saat membuat/mengubah jadwal agar tidak ada dua aturan dengan rentang jam bertabrakan.
 *
 * @return array<int, array<string,mixed>>
 */
function labFindOverlappingRules(mysqli $conn, int $labId, int $dayOfWeek, string $startTime, string $endTime, int $excludeId = 0): array {
    $found = [];
    $chk = $conn->query("SHOW TABLES LIKE 'lab_fixed_schedules'");
    if (!$chk || $chk->num_rows === 0) return $found;

    $sql = "SELECT id, day_of_week, start_time, end_time, note FROM lab_fixed_schedules WHERE lab_id = ? AND day_of_week = ?";
    $types = "ii";
    $params = [$labId, $dayOfWeek];
    if ($excludeId > 0) {
        $sql .= " AND id <> ?";
        $types .= "i";
        $params[] = $excludeId;
    }
    $st = $conn->prepare($sql);
    if (!$st) return $found;
    $st->bind_param($types, ...$params);
    $st->execute();
    $res = $st->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        if (labTimesOverlap($startTime, $endTime, (string) $row['start_time'], (string) $row['end_time'])) {
            $found[] = $row;
        }
    }
    $st->close();
    return $found;
}
