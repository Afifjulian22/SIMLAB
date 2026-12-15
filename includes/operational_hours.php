<?php
// Helper jam operasional & hari libur akademik (pengaturan admin).

function opsDefaultConfig(): array
{
    return [
        "jam_senin_kamis" => "08.00 - 17.00",
        "status_senin_kamis" => "Normal",
        "jam_jumat" => "08.00 - 16.30",
        "status_jumat" => "Normal",
        "jam_sabtu" => "09.00 - 12.00",
        "status_sabtu" => "Terbatas",
        "jam_minggu" => "Tutup",
        "status_minggu" => "Tutup",
        "holidays" => ["17 Agu 2026", "25 Des 2026", "1 Jan 2027"],
    ];
}

function opsTableExists(mysqli $conn, string $table): bool
{
    $chk = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    return $chk && $chk->num_rows > 0;
}

function opsLoadConfig(mysqli $conn): array
{
    $cfg = opsDefaultConfig();

    $table = opsTableExists($conn, "system_settings") ? "system_settings" : (opsTableExists($conn, "settings") ? "settings" : null);
    if ($table === null) {
        return $cfg;
    }

    if ($table === "system_settings") {
        $res = $conn->query("SELECT setting_key, setting_value FROM system_settings");
    } else {
        $res = $conn->query("SELECT key_name, val FROM settings");
    }

    while ($res && ($row = $res->fetch_assoc())) {
        $key = (string) ($row["setting_key"] ?? $row["key_name"] ?? "");
        $val = (string) ($row["setting_value"] ?? $row["val"] ?? "");
        if ($key === "holidays_json") {
            $decoded = json_decode($val, true);
            if (is_array($decoded)) {
                $cfg["holidays"] = array_values(array_filter(array_map("strval", $decoded)));
            }
        } elseif (array_key_exists($key, $cfg) && $key !== "holidays") {
            $cfg[$key] = $val;
        }
    }
    return $cfg;
}

function opsDayName(int $dow): string
{
    $map = [1 => "Senin", 2 => "Selasa", 3 => "Rabu", 4 => "Kamis", 5 => "Jumat", 6 => "Sabtu", 7 => "Minggu"];
    return $map[$dow] ?? "Hari";
}

function opsParseTimeRange(string $raw): ?array
{
    $raw = trim($raw);
    if ($raw === "" || stripos($raw, "tutup") !== false) {
        return null;
    }
    if (!preg_match('/(\d{1,2})[.:](\d{2})\s*-\s*(\d{1,2})[.:](\d{2})/', $raw, $m)) {
        return null;
    }
    $start = sprintf("%02d:%02d", (int) $m[1], (int) $m[2]);
    $end = sprintf("%02d:%02d", (int) $m[3], (int) $m[4]);
    return ($end > $start) ? [$start, $end] : null;
}

function opsParseHolidayDate(string $raw): ?string
{
    $raw = trim($raw);
    if ($raw === "") {
        return null;
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw)) {
        return $raw;
    }

    $months = [
        "jan" => 1, "feb" => 2, "mar" => 3, "apr" => 4, "mei" => 5, "jun" => 6,
        "jul" => 7, "agu" => 8, "ags" => 8, "aug" => 8, "sep" => 9, "okt" => 10,
        "oct" => 10, "nov" => 11, "des" => 12, "dec" => 12,
    ];

    if (preg_match('/^(\d{1,2})\s+([a-zA-Z]+)\s+(\d{4})$/', $raw, $m)) {
        $mon = strtolower(substr($m[2], 0, 3));
        if (isset($months[$mon])) {
            return sprintf("%04d-%02d-%02d", (int) $m[3], $months[$mon], (int) $m[1]);
        }
    }
    return null;
}

/**
 * Validasi booking terhadap jam operasional admin & hari libur akademik.
 *
 * @return array{ok:bool, message:string, range:?array}
 */
function opsCheckBooking(mysqli $conn, string $date, string $startTime, string $endTime): array
{
    $cfg = opsLoadConfig($conn);
    $dayName = opsDayName((int) date("N", strtotime($date)));

    foreach ($cfg["holidays"] as $holiday) {
        $holidayDate = opsParseHolidayDate((string) $holiday);
        if ($holidayDate !== null && $holidayDate === $date) {
            $holidayLabel = date("d M Y", strtotime($holidayDate));
            return [
                "ok" => false,
                "message" => "Tanggal {$holidayLabel} adalah hari libur akademik. Booking tidak diperbolehkan.",
                "range" => null,
            ];
        }
    }

    $dow = (int) date("N", strtotime($date));
    if ($dow <= 4) {
        $timeRaw = (string) ($cfg["jam_senin_kamis"] ?? "08.00 - 17.00");
        $statusRaw = (string) ($cfg["status_senin_kamis"] ?? "Normal");
    } elseif ($dow === 5) {
        $timeRaw = (string) ($cfg["jam_jumat"] ?? "08.00 - 16.30");
        $statusRaw = (string) ($cfg["status_jumat"] ?? "Normal");
    } elseif ($dow === 6) {
        $timeRaw = (string) ($cfg["jam_sabtu"] ?? "09.00 - 12.00");
        $statusRaw = (string) ($cfg["status_sabtu"] ?? "Terbatas");
    } else {
        $timeRaw = (string) ($cfg["jam_minggu"] ?? "Tutup");
        $statusRaw = (string) ($cfg["status_minggu"] ?? "Tutup");
    }

    if (stripos($statusRaw, "tutup") !== false || stripos($timeRaw, "tutup") !== false) {
        return [
            "ok" => false,
            "message" => "Laboratorium tutup pada hari {$dayName}. Silakan pilih tanggal lain.",
            "range" => null,
        ];
    }

    $range = opsParseTimeRange($timeRaw);
    if ($range === null) {
        return [
            "ok" => false,
            "message" => "Jam operasional hari {$dayName} belum diatur admin. Hubungi administrator.",
            "range" => null,
        ];
    }

    $start = substr($startTime, 0, 5);
    $end = substr($endTime, 0, 5);
    if ($start < $range[0] || $end > $range[1]) {
        return [
            "ok" => false,
            "message" => "Booking di luar jam operasional. Jam operasional hari {$dayName} adalah {$range[0]} - {$range[1]} WIB.",
            "range" => $range,
        ];
    }

    return ["ok" => true, "message" => "", "range" => $range];
}

/** Label jam operasional untuk ditampilkan di form booking. */
function opsHoursLabel(mysqli $conn, string $date): string
{
    $cfg = opsLoadConfig($conn);
    $dow = (int) date("N", strtotime($date));
    if ($dow <= 4) $raw = (string) $cfg["jam_senin_kamis"];
    elseif ($dow === 5) $raw = (string) $cfg["jam_jumat"];
    elseif ($dow === 6) $raw = (string) $cfg["jam_sabtu"];
    else $raw = (string) $cfg["jam_minggu"];
    return opsDayName($dow) . ": " . $raw;
}
