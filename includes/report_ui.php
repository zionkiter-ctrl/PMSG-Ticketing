<?php
declare(strict_types=1);

// Small charts for admin/reports.php. No chart library and no style attributes (CSP): bar sizes are SVG geometry,
// text stays in HTML so it does not shrink on phones. Each bar has a <title> tooltip; every chart also has its
// numbers in a table on the page (accessibility). Colours: --rep-a / --rep-b / --star tokens (light + dark).
require_once __DIR__ . '/icons.php';

// One series as horizontal bars: [[label, value, extra text], ...]. $max: the scale (default: largest value).
function chart_hbars(array $items, string $class = 'bar-a', ?float $max = null, string $suffix = ''): string
{
    if (!$items) {
        return '<p class="muted">No tickets in this period.</p>';
    }
    $max = $max ?? max(1, ...array_map(fn($i) => (float) $i[1], $items));
    $html = '<ul class="hbars">';
    foreach ($items as [$label, $value, $extra]) {
        $w = $max > 0 ? max(0, min(100, $value / $max * 100)) : 0;
        $html .= '<li><span class="hbar-label">' . e((string) $label) . '</span>'
               . '<svg class="hbar-track" viewBox="0 0 100 10" preserveAspectRatio="none" aria-hidden="true">'
               . '<rect class="' . e($class) . '" x="0" y="0" width="' . round($w, 2) . '" height="10" rx="1.2"><title>'
               . e($label . ': ' . $value . $suffix) . '</title></rect></svg>'
               . '<span class="hbar-value">' . e($value . $suffix) . ($extra !== '' ? ' <span class="muted">' . e((string) $extra) . '</span>' : '')
               . '</span></li>';
    }
    return $html . '</ul>';
}

// Two series as paired horizontal bars per row: [[label, a, b], ...], legend names [$nameA, $nameB].
function chart_hbars_pair(array $items, array $names): string
{
    if (!$items) {
        return '<p class="muted">No tickets in this period.</p>';
    }
    $max = max(1, ...array_map(fn($i) => max((float) $i[1], (float) $i[2]), $items));
    $html = chart_legend([['bar-a', $names[0]], ['bar-b', $names[1]]]) . '<ul class="hbars hbars-pair">';
    foreach ($items as [$label, $a, $b]) {
        $html .= '<li><span class="hbar-label">' . e((string) $label) . '</span><span class="hbar-pair">';
        foreach ([[$a, 'bar-a', $names[0]], [$b, 'bar-b', $names[1]]] as [$v, $cls, $name]) {
            $html .= '<span class="hbar-line"><svg class="hbar-track" viewBox="0 0 100 10" preserveAspectRatio="none" aria-hidden="true">'
                   . '<rect class="' . $cls . '" x="0" y="0" width="' . round($v / $max * 100, 2) . '" height="10" rx="1.2"><title>'
                   . e("{$label}: {$v} {$name}") . '</title></rect></svg><span class="hbar-value">' . (int) $v . '</span></span>';
        }
        $html .= '</span></li>';
    }
    return $html . '</ul>';
}

function chart_legend(array $keys): string
{
    $html = '<p class="chart-legend">';
    foreach ($keys as [$cls, $name]) {
        $html .= '<span><svg viewBox="0 0 10 10" aria-hidden="true"><rect class="' . e($cls) . '" width="10" height="10" rx="2"/></svg>'
               . e($name) . '</span>';
    }
    return $html . '</p>';
}

// Created vs resolved per period bucket: [[label, created, resolved], ...] as grouped columns.
function chart_trend(array $buckets): string
{
    if (!$buckets) {
        return '<p class="muted">No tickets in this period.</p>';
    }
    $n = count($buckets);
    $max = max(1, ...array_map(fn($b) => max($b[1], $b[2]), $buckets));
    $top = (int) (ceil($max / 4) * 4) ?: 4;                    // round axis top to a multiple of 4
    $slot = 100 / $n;
    $barW = $slot * 0.36;
    $gap = $slot * 0.04;                                       // surface gap between the pair
    $svg = '<svg class="trend-plot" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">';
    foreach ([0.25, 0.5, 0.75] as $g) {
        $svg .= '<line class="grid-line" x1="0" x2="100" y1="' . (100 - $g * 100) . '" y2="' . (100 - $g * 100) . '" vector-effect="non-scaling-stroke"/>';
    }
    foreach ($buckets as $i => [$label, $created, $resolved]) {
        $x = $i * $slot + ($slot - 2 * $barW - $gap) / 2;
        foreach ([[$created, 'bar-a', 'raised', 0], [$resolved, 'bar-b', 'resolved', 1]] as [$v, $cls, $what, $k]) {
            $h = $v / $top * 100;
            $svg .= '<rect class="' . $cls . '" x="' . round($x + $k * ($barW + $gap), 3) . '" y="' . round(100 - $h, 3)
                  . '" width="' . round($barW, 3) . '" height="' . round($h, 3) . '"><title>'
                  . e("{$label}: {$v} {$what}") . '</title></rect>';
        }
    }
    $svg .= '<line class="axis-line" x1="0" x2="100" y1="100" y2="100" vector-effect="non-scaling-stroke"/></svg>';
    $thin = $n > 16 ? ' thin-4' : ($n > 8 ? ' thin-2' : '');
    $xs = '<div class="trend-x' . $thin . '">';
    foreach ($buckets as [$label]) {
        $xs .= '<span>' . e($label) . '</span>';
    }
    $xs .= '</div>';
    $ys = '<div class="trend-y" aria-hidden="true"><span>' . $top . '</span><span>' . ($top / 2) . '</span><span>0</span></div>';
    return chart_legend([['bar-a', 'Raised'], ['bar-b', 'Resolved']])
         . '<div class="trend">' . $ys . '<div class="trend-main">' . $svg . $xs . '</div></div>';
}

// A summary table (REPORT_TABLE_HEAD columns) with a CSV link above it.
function report_table(string $caption, array $rows, string $csvHref, string $firstHead = 'Group'): string
{
    $head = REPORT_TABLE_HEAD;
    $head[0] = $firstHead;
    // $csvHref '' = no download link (Roles & permissions: "Reports: Export" is off).
    $html = '<div class="report-table-head"><h3>' . e($caption) . '</h3>' . ($csvHref !== '' ? '<a class="link-btn" href="' . e($csvHref) . '">'
          . icon('arrow-down', 14) . ' Download CSV</a>' : '') . '</div>';
    if (!$rows) {
        return $html . '<p class="muted">No tickets in this period.</p>';
    }
    $html .= '<div class="table-wrap"><table class="report-table"><thead><tr>';
    foreach ($head as $i => $h) {
        $html .= '<th scope="col"' . ($i > 0 ? ' class="num"' : '') . '>' . e($h) . '</th>';
    }
    $html .= '</tr></thead><tbody>';
    foreach ($rows as $r) {
        $html .= '<tr>';
        foreach ($r as $i => $v) {
            $html .= $i === 0 ? '<th scope="row">' . e((string) $v) . '</th>'
                              : '<td class="num" data-label="' . e($head[$i]) . '">' . e((string) $v) . '</td>';
        }
        $html .= '</tr>';
    }
    return $html . '</tbody></table></div>';
}
