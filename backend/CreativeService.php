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
            $engagements = MetricsCalculator::parseInt($this->value($row, ['Total Engagements', 'Engagements']));
            $leads = MetricsCalculator::parseInt($this->value($row, ['Leads', 'Qualified Leads']));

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
                    'engagements' => 0,
                    'leads' => 0,
                ];
            }

            $grouped[$creative]['spend'] += $spend;
            $grouped[$creative]['impressions'] += $impressions;
            $grouped[$creative]['clicks'] += $clicks;
            $grouped[$creative]['engagements'] += $engagements;
            $grouped[$creative]['leads'] += $leads;
        }

        $rowsOut = [];
        foreach ($grouped as $creative => $data) {
            $ctr = MetricsCalculator::ctr($data['clicks'], $data['impressions']);
            $conversionRate = round(MetricsCalculator::safeDivide($data['leads'], $data['clicks']) * 100.0, 2);
            $rowsOut[] = [
                'creative' => $creative,
                'headline' => $data['headline'],
                'intro' => $data['intro'],
                'spend' => $data['spend'],
                'impressions' => $data['impressions'],
                'clicks' => $data['clicks'],
                'engagements' => $data['engagements'],
                'ctr' => $ctr,
                'leads' => $data['leads'],
                'conversion_rate' => $conversionRate,
            ];
        }

        usort($rowsOut, function ($a, $b) {
            return $b['spend'] <=> $a['spend'];
        });

        $totalSpend = array_sum(array_column($rowsOut, 'spend'));
        $totalImpressions = array_sum(array_column($rowsOut, 'impressions'));
        $totalClicks = array_sum(array_column($rowsOut, 'clicks'));
        $totalEngagements = array_sum(array_column($rowsOut, 'engagements'));
        $totalLeads = array_sum(array_column($rowsOut, 'leads'));

        $summary = [
            'spend' => $totalSpend,
            'impressions' => $totalImpressions,
            'clicks' => $totalClicks,
            'engagements' => $totalEngagements,
            'ctr' => MetricsCalculator::ctr($totalClicks, $totalImpressions),
            'leads' => $totalLeads,
            'conversion_rate' => round(MetricsCalculator::safeDivide($totalLeads, $totalClicks) * 100.0, 2),
            'cpc' => MetricsCalculator::cpc($totalSpend, $totalClicks),
            'cpl' => MetricsCalculator::cpl($totalSpend, $totalLeads),
            'creatives' => count($rowsOut),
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
