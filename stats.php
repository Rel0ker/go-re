<?php
require_once 'error_handler.php';

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

require_once 'config.php';
require_once 'functions.php';

if (!checkAdminAuth()) {
    safeRedirect('admin.php');
}

$linkId = isset($_GET['id']) && is_numeric($_GET['id']) ? (int)$_GET['id'] : null;
$period = isset($_GET['period']) ? $_GET['period'] : '30';
$periodMap = [
    '1' => 1,
    '7' => 7,
    '30' => 30,
    '90' => 90,
    'all' => 0,
];
if (!isset($periodMap[$period])) {
    $period = '30';
}
$days = $periodMap[$period];

$link = $linkId ? getLinkById($linkId) : null;
if ($linkId && !$link) {
    safeRedirect('stats.php');
}

$analytics = getClickAnalytics($linkId, $days);
$siteBrand = defined('SITE_BRAND') ? SITE_BRAND : 'RELink';

$periodLabels = [
    '1' => '24 часа',
    '7' => '7 дней',
    '30' => '30 дней',
    '90' => '90 дней',
    'all' => 'Всё время',
];

function statsPercent($value, $total) {
    if ($total <= 0) {
        return 0;
    }
    return round(($value / $total) * 100, 1);
}

function statsBar($value, $total) {
    $p = $total > 0 ? min(100, ($value / $total) * 100) : 0;
    return number_format($p, 1, '.', '');
}

$visibleCountries = array_values(array_filter($analytics['countries'], function ($c) {
    return strtoupper((string)($c['country_code'] ?? '')) !== 'UA';
}));
$visibleRegions = array_values(array_filter($analytics['regions'] ?? [], function ($r) {
    return strtoupper((string)($r['country_code'] ?? '')) !== 'UA';
}));
$visiblePoints = array_values(array_filter($analytics['geo_points'], function ($p) {
    return strtoupper((string)($p['country_code'] ?? '')) !== 'UA';
}));

$chartLabels = json_encode($analytics['timeseries']['labels'], JSON_UNESCAPED_UNICODE);
$chartValues = json_encode($analytics['timeseries']['values']);
$countryLabels = json_encode(array_map(function ($c) {
    return ($c['flag'] ?? '') . ' ' . $c['country'];
}, array_slice($visibleCountries, 0, 8)), JSON_UNESCAPED_UNICODE);
$countryValues = json_encode(array_map(function ($c) {
    return (int)$c['cnt'];
}, array_slice($visibleCountries, 0, 8)));
$deviceLabels = json_encode(array_map(function ($d) {
    return deviceLabel($d['device'] ?? 'desktop');
}, $analytics['devices']), JSON_UNESCAPED_UNICODE);
$deviceValues = json_encode(array_map(function ($d) {
    return (int)$d['cnt'];
}, $analytics['devices']));
$browserLabels = json_encode(array_column($analytics['browsers'], 'browser'), JSON_UNESCAPED_UNICODE);
$browserValues = json_encode(array_map('intval', array_column($analytics['browsers'], 'cnt')));
$geoPoints = json_encode($visiblePoints, JSON_UNESCAPED_UNICODE);
$geoCountries = json_encode($visibleCountries, JSON_UNESCAPED_UNICODE);
$geoRegions = json_encode($visibleRegions, JSON_UNESCAPED_UNICODE);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Статистика<?php echo $link ? ' · ' . htmlspecialchars($link['short_code']) : ''; ?> - <?php echo htmlspecialchars($siteBrand); ?></title>
    <link rel="icon" type="image/svg+xml" href="favicon.svg">
    <meta name="robots" content="noindex, nofollow">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/topojson-client@3.1.0/dist/topojson-client.min.js"></script>
    <style>
        #geoMap { background: #070b14; }
        .leaflet-container { background: #070b14; font-family: inherit; }
        .leaflet-control-zoom a { background: #1f2937 !important; color: #e5e7eb !important; border-color: #374151 !important; }
        .leaflet-control-zoom a:hover { background: #374151 !important; }
        .leaflet-control-attribution { display: none !important; }
        .leaflet-popup-content-wrapper, .leaflet-popup-tip { background: #111827; color: #f3f4f6; box-shadow: 0 10px 30px rgba(0,0,0,.4); }
        .leaflet-popup-content { margin: 10px 12px; font-size: 13px; }
        .geo-legend { position: absolute; left: 12px; bottom: 12px; z-index: 500; background: rgba(17,24,39,.88); border: 1px solid #374151; border-radius: 12px; padding: 10px 12px; font-size: 11px; color: #d1d5db; }
        .geo-legend-bar { height: 8px; width: 140px; border-radius: 999px; margin: 6px 0; background: linear-gradient(90deg, #1e3a5f, #38bdf8); }
    </style>
</head>
<body class="bg-gray-900 text-white min-h-screen antialiased">
    <div class="container mx-auto px-4 py-8 max-w-7xl">
        <header class="mb-8 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <p class="text-sm text-gray-400 mb-1">
                    <a href="admin.php" class="hover:text-white">Админка</a>
                    <span class="mx-2">/</span>
                    <?php if ($link): ?>
                        <a href="stats.php" class="hover:text-white">Статистика</a>
                        <span class="mx-2">/</span>
                        <span><?php echo htmlspecialchars($link['short_code']); ?></span>
                    <?php else: ?>
                        Статистика
                    <?php endif; ?>
                </p>
                <h1 class="text-3xl font-semibold">
                    <?php echo $link ? 'Переходы по ссылке' : 'Аналитика переходов'; ?>
                </h1>
                <?php if ($link): ?>
                    <p class="text-gray-400 mt-2 font-mono text-sm break-all">
                        <?php echo htmlspecialchars(SITE_URL . '/' . $link['short_code']); ?>
                        → <?php echo htmlspecialchars($link['original_url']); ?>
                    </p>
                <?php endif; ?>
            </div>
            <div class="flex flex-wrap gap-2">
                <?php foreach ($periodLabels as $key => $label): ?>
                    <a href="stats.php?<?php echo $linkId ? 'id=' . $linkId . '&' : ''; ?>period=<?php echo $key; ?>"
                       class="px-3 py-1.5 rounded-xl text-sm border transition <?php echo $period === $key ? 'bg-blue-600 border-blue-500 text-white' : 'bg-gray-800 border-gray-700 text-gray-300 hover:border-gray-500'; ?>">
                        <?php echo $label; ?>
                    </a>
                <?php endforeach; ?>
                <a href="admin.php" class="px-3 py-1.5 rounded-xl text-sm bg-gray-800 border border-gray-700 hover:bg-gray-700">Назад</a>
            </div>
        </header>

        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-8">
            <div class="bg-gray-800 border border-gray-700 rounded-2xl p-5">
                <p class="text-xs text-gray-400 mb-1">Переходы</p>
                <p class="text-3xl font-semibold"><?php echo (int)$analytics['total']; ?></p>
            </div>
            <div class="bg-gray-800 border border-gray-700 rounded-2xl p-5">
                <p class="text-xs text-gray-400 mb-1">Уникальные IP</p>
                <p class="text-3xl font-semibold"><?php echo (int)$analytics['unique']; ?></p>
            </div>
            <div class="bg-gray-800 border border-gray-700 rounded-2xl p-5">
                <p class="text-xs text-gray-400 mb-1">Сегодня</p>
                <p class="text-3xl font-semibold"><?php echo (int)$analytics['today']; ?></p>
            </div>
            <div class="bg-gray-800 border border-gray-700 rounded-2xl p-5">
                <p class="text-xs text-gray-400 mb-1">За 7 дней</p>
                <p class="text-3xl font-semibold"><?php echo (int)$analytics['week']; ?></p>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
            <div class="lg:col-span-2 bg-gray-800 border border-gray-700 rounded-2xl p-6">
                <h2 class="text-lg font-semibold mb-4">Динамика переходов</h2>
                <div class="h-72">
                    <canvas id="clicksChart"></canvas>
                </div>
            </div>
            <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6">
                <h2 class="text-lg font-semibold mb-4">Страны</h2>
                <div class="h-72">
                    <canvas id="countryChart"></canvas>
                </div>
            </div>
        </div>

        <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6 mb-8">
            <h2 class="text-lg font-semibold mb-4">География</h2>
            <div class="relative h-[70vh] min-h-[420px] mb-2 rounded-xl overflow-hidden border border-gray-700">
                <div id="geoMap" class="w-full h-full"></div>
                <div class="geo-legend">
                    <div>Меньше → больше переходов</div>
                    <div class="geo-legend-bar"></div>
                    <div class="text-gray-400">Страны и области крупных стран</div>
                </div>
                <?php if (empty($visibleCountries) && empty($visiblePoints)): ?>
                    <div class="absolute inset-0 flex items-center justify-center text-gray-500 text-sm z-[400]">Пока нет геоданных</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
            <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6">
                <h2 class="text-lg font-semibold mb-4">Страны и области</h2>
                <div class="space-y-3 max-h-[28rem] overflow-y-auto pr-1">
                    <?php if (empty($visibleCountries)): ?>
                        <p class="text-gray-500 text-sm">Пока нет данных по странам</p>
                    <?php endif; ?>
                    <?php
                    $regionsByCountry = [];
                    foreach ($visibleRegions as $regionRow) {
                        $code = $regionRow['country_code'] ?: '??';
                        $regionsByCountry[$code][] = $regionRow;
                    }
                    foreach ($visibleCountries as $country):
                        $code = $country['country_code'] ?: '??';
                        $countryRegions = $regionsByCountry[$code] ?? [];
                    ?>
                        <div>
                            <div class="flex justify-between text-sm mb-1">
                                <span><?php echo $country['flag']; ?> <?php echo htmlspecialchars($country['country']); ?></span>
                                <span class="text-gray-400"><?php echo (int)$country['cnt']; ?> · <?php echo statsPercent($country['cnt'], $analytics['total']); ?>%</span>
                            </div>
                            <div class="h-1.5 bg-gray-700 rounded-full overflow-hidden">
                                <div class="h-full bg-blue-500 rounded-full" style="width: <?php echo statsBar($country['cnt'], $analytics['total']); ?>%"></div>
                            </div>
                            <?php if (count($countryRegions) > 0): ?>
                                <div class="mt-2 ml-4 space-y-1.5">
                                    <?php foreach ($countryRegions as $regionRow): ?>
                                        <div class="flex justify-between text-xs text-gray-400">
                                            <span><?php echo htmlspecialchars($regionRow['region']); ?></span>
                                            <span><?php echo (int)$regionRow['cnt']; ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6">
                <h2 class="text-lg font-semibold mb-4">Города</h2>
                <div class="space-y-3">
                    <?php if (empty($analytics['cities'])): ?>
                        <p class="text-gray-500 text-sm">Пока нет данных по городам</p>
                    <?php endif; ?>
                    <?php foreach ($analytics['cities'] as $city): ?>
                        <?php if (strtoupper((string)($city['country_code'] ?? '')) === 'UA') continue; ?>
                        <div>
                            <div class="flex justify-between text-sm mb-1">
                                <span><?php echo countryFlagEmoji($city['country_code']); ?> <?php echo htmlspecialchars($city['city']); ?><?php echo $city['country'] ? ' · ' . htmlspecialchars(countryNameRu($city['country_code'], $city['country'])) : ''; ?></span>
                                <span class="text-gray-400"><?php echo (int)$city['cnt']; ?></span>
                            </div>
                            <div class="h-1.5 bg-gray-700 rounded-full overflow-hidden">
                                <div class="h-full bg-emerald-500 rounded-full" style="width: <?php echo statsBar($city['cnt'], $analytics['total']); ?>%"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
            <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6">
                <h2 class="text-lg font-semibold mb-4">Источники переходов</h2>
                <div class="space-y-3">
                    <?php if (empty($analytics['referrers'])): ?>
                        <p class="text-gray-500 text-sm">Нет источников</p>
                    <?php endif; ?>
                    <?php foreach ($analytics['referrers'] as $ref): ?>
                        <div class="flex justify-between text-sm">
                            <span class="text-gray-200"><?php echo htmlspecialchars($ref['referer_source']); ?></span>
                            <span class="text-gray-400"><?php echo (int)$ref['cnt']; ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6">
                <h2 class="text-lg font-semibold mb-4">Устройства</h2>
                <div class="h-52 mb-4"><canvas id="deviceChart"></canvas></div>
            </div>
            <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6">
                <h2 class="text-lg font-semibold mb-4">Браузеры</h2>
                <div class="h-52"><canvas id="browserChart"></canvas></div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
            <div class="bg-gray-800 border border-gray-700 rounded-2xl overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-700">
                    <h2 class="text-lg font-semibold">Откуда пришли</h2>
                    <p class="text-xs text-gray-400 mt-1">Полные адреса referer</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="text-gray-400 text-xs uppercase">
                            <tr>
                                <th class="px-6 py-3 text-left">Источник</th>
                                <th class="px-6 py-3 text-left">Адрес</th>
                                <th class="px-6 py-3 text-right">Переходы</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-700">
                            <?php if (empty($analytics['referer_urls'])): ?>
                                <tr><td colspan="3" class="px-6 py-6 text-gray-500">Прямые заходы или referer не передан</td></tr>
                            <?php endif; ?>
                            <?php foreach ($analytics['referer_urls'] as $row): ?>
                                <tr>
                                    <td class="px-6 py-3 whitespace-nowrap"><?php echo htmlspecialchars($row['referer_source']); ?></td>
                                    <td class="px-6 py-3 max-w-xs truncate text-blue-300" title="<?php echo htmlspecialchars($row['referer']); ?>">
                                        <?php echo htmlspecialchars($row['referer']); ?>
                                    </td>
                                    <td class="px-6 py-3 text-right"><?php echo (int)$row['cnt']; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6">
                <h2 class="text-lg font-semibold mb-4">ОС</h2>
                <div class="space-y-3">
                    <?php foreach ($analytics['os'] as $os): ?>
                        <div>
                            <div class="flex justify-between text-sm mb-1">
                                <span><?php echo htmlspecialchars($os['os']); ?></span>
                                <span class="text-gray-400"><?php echo (int)$os['cnt']; ?></span>
                            </div>
                            <div class="h-1.5 bg-gray-700 rounded-full overflow-hidden">
                                <div class="h-full bg-purple-500 rounded-full" style="width: <?php echo statsBar($os['cnt'], $analytics['total']); ?>%"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if (empty($analytics['os'])): ?>
                        <p class="text-gray-500 text-sm">Нет данных</p>
                    <?php endif; ?>
                </div>

                <?php if (!$link && !empty($analytics['top_links'])): ?>
                    <h3 class="text-sm font-semibold mt-8 mb-3 text-gray-300">Топ ссылок</h3>
                    <div class="space-y-2">
                        <?php foreach ($analytics['top_links'] as $top): ?>
                            <div class="flex justify-between text-sm gap-3">
                                <span class="font-mono text-blue-400"><?php echo htmlspecialchars($top['short_code']); ?></span>
                                <span class="text-gray-400"><?php echo (int)$top['cnt']; ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="bg-gray-800 border border-gray-700 rounded-2xl overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-700">
                <h2 class="text-lg font-semibold">Последние переходы</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-gray-400 text-xs uppercase">
                        <tr>
                            <th class="px-4 py-3 text-left">Время</th>
                            <?php if (!$link): ?><th class="px-4 py-3 text-left">Ссылка</th><?php endif; ?>
                            <th class="px-4 py-3 text-left">Гео</th>
                            <th class="px-4 py-3 text-left">Источник</th>
                            <th class="px-4 py-3 text-left">Устройство</th>
                            <th class="px-4 py-3 text-left">IP</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-700">
                        <?php if (empty($analytics['recent'])): ?>
                            <tr><td colspan="6" class="px-6 py-10 text-center text-gray-500">Переходов пока нет. Как только кто-то откроет ссылку, здесь появится детальная статистика.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($analytics['recent'] as $click): ?>
                            <tr class="hover:bg-gray-750">
                                <td class="px-4 py-3 whitespace-nowrap text-gray-300">
                                    <?php echo htmlspecialchars(date('d.m.Y H:i', strtotime($click['created_at']))); ?>
                                </td>
                                <?php if (!$link): ?>
                                    <td class="px-4 py-3 font-mono text-blue-400"><?php echo htmlspecialchars($click['short_code']); ?></td>
                                <?php endif; ?>
                                <td class="px-4 py-3">
                                    <?php echo strtoupper((string)($click['country_code'] ?? '')) === 'UA' ? '🌍' : $click['flag']; ?>
                                    <?php echo htmlspecialchars($click['country'] ?: '—'); ?>
                                    <?php if (!empty($click['region'])): ?>
                                        <span class="text-gray-500">· <?php echo htmlspecialchars($click['region']); ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($click['city'])): ?>
                                        <span class="text-gray-500">· <?php echo htmlspecialchars($click['city']); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3 max-w-xs">
                                    <div><?php echo htmlspecialchars($click['referer_source'] ?: 'Прямой переход'); ?></div>
                                    <?php if (!empty($click['referer']) && $click['referer_source'] !== 'Прямой переход'): ?>
                                        <div class="text-xs text-gray-500 truncate" title="<?php echo htmlspecialchars($click['referer']); ?>">
                                            <?php echo htmlspecialchars($click['referer']); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3 text-gray-300">
                                    <?php echo htmlspecialchars($click['device_label']); ?>
                                    · <?php echo htmlspecialchars($click['browser']); ?>
                                    · <?php echo htmlspecialchars($click['os']); ?>
                                </td>
                                <td class="px-4 py-3 font-mono text-xs text-gray-400">
                                    <?php echo htmlspecialchars($click['ip'] ?? ''); ?>
                                    <?php if (!empty($click['isp'])): ?>
                                        <div class="text-gray-600"><?php echo htmlspecialchars($click['isp']); ?></div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        const gridColor = 'rgba(255,255,255,0.06)';
        const textColor = '#9ca3af';
        Chart.defaults.color = textColor;
        Chart.defaults.borderColor = gridColor;
        Chart.defaults.font.family = 'ui-sans-serif, system-ui, sans-serif';

        const palette = ['#60a5fa', '#34d399', '#a78bfa', '#f472b6', '#fbbf24', '#22d3ee', '#fb7185', '#818cf8'];

        new Chart(document.getElementById('clicksChart'), {
            type: 'line',
            data: {
                labels: <?php echo $chartLabels; ?>,
                datasets: [{
                    label: 'Переходы',
                    data: <?php echo $chartValues; ?>,
                    borderColor: '#60a5fa',
                    backgroundColor: 'rgba(96,165,250,0.15)',
                    fill: true,
                    tension: 0.35,
                    pointRadius: 2,
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { grid: { color: gridColor } },
                    y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: gridColor } }
                }
            }
        });

        new Chart(document.getElementById('countryChart'), {
            type: 'doughnut',
            data: {
                labels: <?php echo $countryLabels; ?>,
                datasets: [{
                    data: <?php echo $countryValues; ?>,
                    backgroundColor: palette,
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom', labels: { boxWidth: 10 } } }
            }
        });

        new Chart(document.getElementById('deviceChart'), {
            type: 'doughnut',
            data: {
                labels: <?php echo $deviceLabels; ?>,
                datasets: [{
                    data: <?php echo $deviceValues; ?>,
                    backgroundColor: ['#60a5fa', '#34d399', '#fbbf24'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom', labels: { boxWidth: 10 } } }
            }
        });

        new Chart(document.getElementById('browserChart'), {
            type: 'bar',
            data: {
                labels: <?php echo $browserLabels; ?>,
                datasets: [{
                    data: <?php echo $browserValues; ?>,
                    backgroundColor: '#818cf8',
                    borderRadius: 8
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { grid: { display: false } },
                    y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: gridColor } }
                }
            }
        });

        (function () {
            const el = document.getElementById('geoMap');
            if (!el || typeof L === 'undefined') return;

            const points = <?php echo $geoPoints; ?> || [];
            const countries = <?php echo $geoCountries; ?> || [];
            const regions = <?php echo $geoRegions; ?> || [];
            const LARGE = { RU: 1, US: 1, CN: 1, CA: 1, BR: 1, AU: 1, IN: 1, KZ: 1, MX: 1, AR: 1, ID: 1 };
            const HIDDEN = { UA: 1 };
            const ISO_NUM = {"4":"AF","8":"AL","12":"DZ","24":"AO","31":"AZ","32":"AR","36":"AU","40":"AT","48":"BH","50":"BD","51":"AM","56":"BE","68":"BO","70":"BA","76":"BR","100":"BG","104":"MM","112":"BY","116":"KH","120":"CM","124":"CA","144":"LK","152":"CL","156":"CN","158":"TW","170":"CO","178":"CG","180":"CD","188":"CR","191":"HR","196":"CY","203":"CZ","208":"DK","218":"EC","222":"SV","231":"ET","233":"EE","246":"FI","250":"FR","276":"DE","288":"GH","300":"GR","320":"GT","324":"GN","332":"HT","340":"HN","344":"HK","348":"HU","352":"IS","356":"IN","360":"ID","364":"IR","368":"IQ","372":"IE","376":"IL","380":"IT","384":"CI","392":"JP","398":"KZ","400":"JO","404":"KE","408":"KP","410":"KR","414":"KW","417":"KG","418":"LA","422":"LB","428":"LV","434":"LY","440":"LT","442":"LU","458":"MY","466":"ML","470":"MT","478":"MR","484":"MX","496":"MN","498":"MD","499":"ME","504":"MA","508":"MZ","512":"OM","516":"NA","524":"NP","528":"NL","554":"NZ","558":"NI","562":"NE","566":"NG","578":"NO","586":"PK","591":"PA","600":"PY","604":"PE","608":"PH","616":"PL","620":"PT","630":"PR","634":"QA","642":"RO","643":"RU","682":"SA","686":"SN","688":"RS","702":"SG","703":"SK","704":"VN","705":"SI","710":"ZA","716":"ZW","724":"ES","752":"SE","756":"CH","760":"SY","762":"TJ","764":"TH","780":"TT","784":"AE","788":"TN","792":"TR","795":"TM","800":"UG","807":"MK","818":"EG","826":"GB","834":"TZ","840":"US","854":"BF","858":"UY","860":"UZ","862":"VE","887":"YE","894":"ZM"};

            const countryCounts = {};
            const countryNames = {};
            countries.forEach(function (c) {
                const code = String(c.country_code || '').toUpperCase();
                if (HIDDEN[code]) return;
                countryCounts[code] = (countryCounts[code] || 0) + Number(c.cnt || 0);
                countryNames[code] = c.country || code;
            });

            function isoOf(feature) {
                const fromId = ISO_NUM[String(feature.id || '')] || '';
                const props = feature.properties || {};
                return fromId || String(props.iso_a2 || props.ISO_A2 || '').toUpperCase();
            }

            function unwrapCoords(coords) {
                if (!coords || !coords.length) return coords;
                if (typeof coords[0][0] === 'number') {
                    const ring = [];
                    let offset = 0;
                    for (let i = 0; i < coords.length; i++) {
                        const lon = coords[i][0];
                        const lat = coords[i][1];
                        if (i > 0) {
                            const prev = ring[i - 1][0];
                            let cur = lon + offset;
                            if (cur - prev > 180) offset -= 360;
                            else if (cur - prev < -180) offset += 360;
                        }
                        ring.push([lon + offset, lat]);
                    }
                    return ring;
                }
                return coords.map(unwrapCoords);
            }

            function unwrapFeature(feature) {
                if (!feature || !feature.geometry || !feature.geometry.coordinates) return feature;
                return {
                    type: 'Feature',
                    id: feature.id,
                    properties: feature.properties,
                    geometry: {
                        type: feature.geometry.type,
                        coordinates: unwrapCoords(feature.geometry.coordinates)
                    }
                };
            }

            function norm(s) {
                return String(s || '').toLowerCase()
                    .replace(/ё/g, 'е')
                    .replace(/[^a-zа-я0-9]+/gi, ' ')
                    .replace(/\b(oblast|obl|krai|kray|republic|republi[ck]a?|autonomous|okrug|ao|province|state|region|governorate|county|край|область|обл|республика|округ|район|провинция|штат|город|г|city|of|the|and|автономн\w*)\b/g, ' ')
                    .replace(/\s+/g, ' ')
                    .trim();
            }

            const regionCounts = {};
            regions.forEach(function (r) {
                const code = String(r.country_code || '').toUpperCase();
                const key = code + ':' + norm(r.region);
                if (!regionCounts[key]) regionCounts[key] = { cnt: 0, name: r.region, code: code };
                regionCounts[key].cnt += Number(r.cnt || 0);
            });

            function colorFor(count, max) {
                if (!count) return '#111827';
                const t = Math.max(0.15, Math.min(1, count / (max || 1)));
                const r = Math.round(30 + (56 - 30) * t);
                const g = Math.round(58 + (189 - 58) * t);
                const b = Math.round(95 + (248 - 95) * t);
                return 'rgb(' + r + ',' + g + ',' + b + ')';
            }

            function pointInRing(pt, ring) {
                let inside = false;
                for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
                    const xi = ring[i][0], yi = ring[i][1];
                    const xj = ring[j][0], yj = ring[j][1];
                    const intersect = ((yi > pt[1]) !== (yj > pt[1])) && (pt[0] < (xj - xi) * (pt[1] - yi) / ((yj - yi) || 1e-12) + xi);
                    if (intersect) inside = !inside;
                }
                return inside;
            }

            function pointInFeature(lng, lat, feature) {
                const g = feature && feature.geometry;
                if (!g) return false;
                const pt = [Number(lng), Number(lat)];
                const polys = g.type === 'Polygon' ? [g.coordinates] : (g.type === 'MultiPolygon' ? g.coordinates : []);
                return polys.some(function (poly) {
                    return pointInRing(pt, poly[0]) && !poly.slice(1).some(function (hole) { return pointInRing(pt, hole); });
                });
            }

            function featureNames(props) {
                return [props.name, props.name_en, props.name_ru, props.name_local, props.gn_name, props.woe_name, props.region, props.admin, props.postal]
                    .filter(Boolean)
                    .map(norm);
            }

            function lookupRegionCount(code, feature) {
                const names = featureNames(feature.properties || {});
                for (let i = 0; i < names.length; i++) {
                    const hit = regionCounts[code + ':' + names[i]];
                    if (hit) return hit;
                }
                return null;
            }

            const map = L.map(el, {
                worldCopyJump: false,
                minZoom: 2,
                maxZoom: 8,
                zoomControl: true,
                maxBounds: [[-85, -180], [85, 180]],
                maxBoundsViscosity: 1
            }).setView([55, 60], 3);

            const maxCountry = Math.max.apply(null, Object.keys(countryCounts).map(function (k) { return countryCounts[k]; }).concat([1]));
            const activeCodes = Object.keys(countryCounts);
            const bounds = [];

            function addBounds(layer) {
                try {
                    const b = layer.getBounds();
                    if (b && b.isValid()) bounds.push(b);
                } catch (e) {}
            }

            async function loadJson(urls) {
                for (let i = 0; i < urls.length; i++) {
                    try {
                        const res = await fetch(urls[i]);
                        if (res.ok) return await res.json();
                    } catch (e) {}
                }
                return null;
            }

            function bindHover(layer, geoLayer) {
                layer.on('mouseover', function () {
                    layer.setStyle({ weight: 1.8, color: '#e0f2fe', fillOpacity: 0.94 });
                    if (layer.bringToFront) layer.bringToFront();
                });
                layer.on('mouseout', function () {
                    geoLayer.resetStyle(layer);
                });
            }

            (async function draw() {
                const [worldTopo, admin] = await Promise.all([
                    loadJson(['https://cdn.jsdelivr.net/npm/world-atlas@2/countries-110m.json']),
                    activeCodes.length ? loadJson([
                        'https://cdn.jsdelivr.net/gh/nvkelso/natural-earth-vector@v5.1.2/geojson/ne_50m_admin_1_states_provinces.geojson',
                        'https://cdn.jsdelivr.net/gh/nvkelso/natural-earth-vector@master/geojson/ne_110m_admin_1_states_provinces.geojson'
                    ]) : Promise.resolve(null)
                ]);

                const matchedCountry = {};
                let regionFeatures = [];

                if (admin && admin.features) {
                    regionFeatures = admin.features.filter(function (f) {
                        const iso = String((f.properties && (f.properties.iso_a2 || f.properties.ISO_A2)) || '').toUpperCase();
                        return !HIDDEN[iso] && countryCounts[iso];
                    }).map(unwrapFeature);

                    regionFeatures.forEach(function (feature) {
                        const props = feature.properties || {};
                        const code = String(props.iso_a2 || props.ISO_A2 || '').toUpperCase();
                        let rec = lookupRegionCount(code, feature);
                        if (!rec) {
                            let extra = 0;
                            points.forEach(function (p) {
                                if (String(p.country_code || '').toUpperCase() !== code) return;
                                if (pointInFeature(p.lon, p.lat, feature)) extra += Number(p.cnt || 0);
                            });
                            if (extra) rec = { cnt: extra, name: props.name_ru || props.name || props.name_en, code: code };
                        }
                        feature._relink = rec;
                        if (rec) matchedCountry[code] = 1;
                    });
                }

                if (worldTopo && typeof topojson !== 'undefined') {
                    const world = topojson.feature(worldTopo, worldTopo.objects.countries);
                    const countryFeatures = (world.features || [])
                        .filter(function (f) {
                            const code = isoOf(f);
                            return !HIDDEN[code] && !LARGE[code];
                        })
                        .map(unwrapFeature);

                    const countryLayer = L.geoJSON({ type: 'FeatureCollection', features: countryFeatures }, {
                        style: function (feature) {
                            const code = isoOf(feature);
                            const cnt = countryCounts[code] || 0;
                            if (!cnt || matchedCountry[code]) {
                                return {
                                    color: '#2b3648',
                                    weight: 0.6,
                                    fillColor: '#151b27',
                                    fillOpacity: 0.95
                                };
                            }
                            return {
                                color: '#7dd3fc',
                                weight: 1,
                                fillColor: colorFor(cnt, maxCountry),
                                fillOpacity: 0.86
                            };
                        },
                        onEachFeature: function (feature, layer) {
                            const code = isoOf(feature);
                            const cnt = countryCounts[code] || 0;
                            if (!cnt || matchedCountry[code]) return;
                            layer.bindPopup('<strong>' + (countryNames[code] || code) + '</strong><br>' + cnt + ' переходов');
                            addBounds(layer);
                        }
                    }).addTo(map);
                    countryLayer.eachLayer(function (layer) {
                        const code = isoOf(layer.feature || {});
                        const cnt = countryCounts[code] || 0;
                        if (cnt && !matchedCountry[code]) bindHover(layer, countryLayer);
                    });
                }

                if (regionFeatures.length) {
                    const regionMax = Math.max.apply(null, regionFeatures.map(function (f) { return f._relink ? f._relink.cnt : 0; }).concat([1]));
                    const regionLayer = L.geoJSON({ type: 'FeatureCollection', features: regionFeatures }, {
                        style: function (feature) {
                            const cnt = feature._relink ? feature._relink.cnt : 0;
                            return {
                                color: cnt ? '#bae6fd' : '#334155',
                                weight: cnt ? 1.1 : 0.4,
                                fillColor: cnt ? colorFor(cnt, regionMax) : '#151b27',
                                fillOpacity: cnt ? 0.88 : 0.08
                            };
                        },
                        onEachFeature: function (feature, layer) {
                            const props = feature.properties || {};
                            const rec = feature._relink;
                            const name = (rec && rec.name) || props.name_ru || props.name || props.name_en || 'Регион';
                            const cnt = rec ? rec.cnt : 0;
                            const country = countryNames[String(props.iso_a2 || '').toUpperCase()] || '';
                            layer.bindPopup('<strong>' + name + '</strong>' + (country ? '<br>' + country : '') + (cnt ? '<br>' + cnt + ' переходов' : ''));
                            if (cnt) addBounds(layer);
                        }
                    }).addTo(map);
                    regionLayer.eachLayer(function (layer) {
                        if (layer.feature && layer.feature._relink) bindHover(layer, regionLayer);
                    });
                }

                if (bounds.length) {
                    const all = bounds[0];
                    bounds.slice(1).forEach(function (b) { all.extend(b); });
                    map.fitBounds(all.pad(0.25), { maxZoom: 6, animate: false });
                }
                setTimeout(function () { map.invalidateSize(); }, 80);
            })();
        })();
    </script>
</body>
</html>
<?php
if (ob_get_level() > 0) {
    @ob_end_flush();
}
?>
