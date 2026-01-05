<?php

class CreativeService
{
    public function buildReport(array $rows): array
    {
        app_log_debug('BACKEND', 'CreativeService', 'BuildReportStart', 'Building creative report.', [
            'row_count' => count($rows),
        ]);

        $grouped = [];

        foreach ($rows as $row) {
            $creative = $this->value($row, ['Creative Name', 'Ad Headline', 'Ad ID']);
            $headline = $this->value($row, ['Ad Headline']);
            $intro = $this->value($row, ['Ad Introduction Text']);

            $spend = MetricsCalculator::parseNumber($this->value($row, ['Total Spent', 'Spend']));
            $impressions = MetricsCalculator::parseInt($this->value($row, ['Impressions']));
            $clicks = MetricsCalculator::parseInt($this->value($row, ['Clicks']));

            if ($creative === '') {
                $creative = 'Untitled Creative';
            }

            if (!isset($grouped[$creative])) {
                $grouped[$creative] = [
                    'creative' => $creative,
                    'headline' => $headline,
                    'intro' => $intro,
                    'spend' => 0.0,
                    'impressions' => 0,
                    'clicks' => 0,
                ];
            }

            $grouped[$creative]['spend'] += $spend;
            $grouped[$creative]['impressions'] += $impressions;
            $grouped[$creative]['clicks'] += $clicks;
        }

        $rowsOut = [];
        foreach ($grouped as $creative => $data) {
            $ctr = MetricsCalculator::ctr($data['clicks'], $data['impressions']);
            $rowsOut[] = [
                'creative' => $creative,
                'headline' => $data['headline'],
                'intro' => $data['intro'],
                'spend' => $data['spend'],
                'impressions' => $data['impressions'],
                'clicks' => $data['clicks'],
                'ctr' => $ctr,
            ];
        }

        usort($rowsOut, function ($a, $b) {
            return $b['spend'] <=> $a['spend'];
        });

        $summary = [
            'spend' => array_sum(array_column($rowsOut, 'spend')),
            'impressions' => array_sum(array_column($rowsOut, 'impressions')),
            'clicks' => array_sum(array_column($rowsOut, 'clicks')),
            'ctr' => MetricsCalculator::ctr(
                array_sum(array_column($rowsOut, 'clicks')),
                array_sum(array_column($rowsOut, 'impressions'))
            ),
        ];

        app_log_debug('BACKEND', 'CreativeService', 'BuildReportComplete', 'Creative report built.', [
            'creatives' => count($rowsOut),
            'spend' => round($summary['spend'], 2),
        ]);

        return [
            'summary' => $summary,
            'rows' => $rowsOut,
        ];
    }

    private function value(array $row, array $keys): string
    {
        foreach ($keys as $key) {
            if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
                return trim((string) $row[$key]);
            }
        }

        return '';
    }
}
