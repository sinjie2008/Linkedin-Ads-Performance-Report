<?php

class DemographicService
{
    public function buildReport(array $rows): array
    {
        app_log_debug('BACKEND', 'DemographicService', 'BuildReportStart', 'Building demographic report.', [
            'row_count' => count($rows),
        ]);

        $sections = [];
        $current = null;

        foreach ($rows as $row) {
            if ($this->isRowEmpty($row)) {
                continue;
            }

            if ($this->isHeaderRow($row)) {
                if ($current !== null) {
                    $sections[] = $this->finalizeSection($current);
                }

                $current = [
                    'title' => trim((string) $row[0]),
                    'columns' => $row,
                    'rows' => [],
                ];
                continue;
            }

            if ($current === null) {
                continue;
            }

            $current['rows'][] = $row;
        }

        if ($current !== null) {
            $sections[] = $this->finalizeSection($current);
        }

        $sections = array_values(array_filter($sections, function ($section) {
            return !empty($section['rows']);
        }));

        app_log_debug('BACKEND', 'DemographicService', 'BuildReportComplete', 'Demographic report built.', [
            'sections' => count($sections),
        ]);

        return [
            'sections' => $sections,
        ];
    }

    private function finalizeSection(array $section): array
    {
        $columns = $section['columns'];
        $map = $this->columnIndexMap($columns);
        $rowsOut = [];

        foreach ($section['rows'] as $row) {
            $segment = $row[$map['segment']] ?? '';
            if (trim((string) $segment) === '') {
                continue;
            }

            $impressions = MetricsCalculator::parseInt($row[$map['impressions']] ?? 0);
            $clicks = MetricsCalculator::parseInt($row[$map['clicks']] ?? 0);
            $ctr = MetricsCalculator::parseNumber($row[$map['ctr']] ?? 0);

            $rowsOut[] = [
                'segment' => trim((string) $segment),
                'impressions' => $impressions,
                'clicks' => $clicks,
                'ctr' => $ctr,
            ];
        }

        usort($rowsOut, function ($a, $b) {
            return $b['impressions'] <=> $a['impressions'];
        });

        $rowsOut = array_slice($rowsOut, 0, 15);

        return [
            'title' => $section['title'],
            'rows' => $rowsOut,
        ];
    }

    private function isHeaderRow(array $row): bool
    {
        $first = strtolower(trim((string) ($row[0] ?? '')));
        if ($first === '') {
            return false;
        }

        if (strpos($first, 'segment') !== false) {
            return true;
        }

        foreach ($row as $cell) {
            if (stripos((string) $cell, 'Impressions') !== false) {
                return true;
            }
        }

        return false;
    }

    private function columnIndexMap(array $columns): array
    {
        $map = [
            'segment' => 0,
            'impressions' => 1,
            'clicks' => 3,
            'ctr' => 5,
        ];

        foreach ($columns as $index => $name) {
            $clean = strtolower(trim((string) $name));
            if ($clean === '') {
                continue;
            }

            if (strpos($clean, 'segment') !== false) {
                $map['segment'] = $index;
            }
            if (strpos($clean, 'impressions') !== false && strpos($clean, 'percent') === false) {
                $map['impressions'] = $index;
            }
            if (strpos($clean, 'clicks') !== false && strpos($clean, 'percent') === false) {
                $map['clicks'] = $index;
            }
            if (strpos($clean, 'click through rate') !== false || $clean === 'click through rate') {
                $map['ctr'] = $index;
            }
        }

        return $map;
    }

    private function isRowEmpty(array $row): bool
    {
        foreach ($row as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }
}
