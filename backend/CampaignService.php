<?php

class CampaignService
{
    public function buildReport(array $rows): array
    {
        app_log_debug('BACKEND', 'CampaignService', 'BuildReportStart', 'Building campaign report.', [
            'row_count' => count($rows),
        ]);

        $tableRows = [];
        $grouped = [];
        $totals = [
            'spend' => 0.0,
            'impressions' => 0,
            'clicks' => 0,
            'engagements' => 0,
            'leads' => 0,
            'conversion_value' => 0.0,
        ];
        $daily = [];
        $objectives = [];
        $hasConversionValue = false;

        foreach ($rows as $row) {
            $campaign = $this->value($row, ['Campaign Name', 'Campaign']);
            $campaignId = $this->value($row, ['Campaign ID', 'Campaign Id']);
            $objective = $this->value($row, ['Campaign Objective', 'Objective']);
            $status = $this->value($row, ['Campaign Status', 'Status']);
            $startDate = $this->value($row, ['Campaign Start Date', 'Start Date (in UTC)', 'Start Date']);
            $endDate = $this->value($row, ['Campaign End Date', 'End Date']);

            $spend = MetricsCalculator::parseNumber($this->value($row, ['Total Spent', 'Spend']));
            $impressions = MetricsCalculator::parseInt($this->value($row, ['Impressions']));
            $clicks = MetricsCalculator::parseInt($this->value($row, ['Clicks']));
            $engagements = MetricsCalculator::parseInt($this->value($row, ['Total Engagements', 'Engagements']));
            $leads = MetricsCalculator::parseInt($this->value($row, ['Leads', 'Qualified Leads']));
            $conversionValueRaw = $this->value($row, ['Total Conversion Value', 'Conversion Value']);
            $roasRaw = $this->value($row, ['Return on Ad Spend', 'ROAS']);
            $conversionValue = MetricsCalculator::parseNumber($conversionValueRaw);
            $roas = MetricsCalculator::parseNumber($roasRaw);
            if ($conversionValueRaw === '' && $roasRaw !== '' && $spend > 0.0) {
                $conversionValue = $roas * $spend;
            }
            if ($conversionValueRaw !== '' || $roasRaw !== '') {
                $hasConversionValue = true;
            }

            $ctr = MetricsCalculator::ctr($clicks, $impressions);
            $cpc = MetricsCalculator::cpc($spend, $clicks);
            $cpl = MetricsCalculator::cpl($spend, $leads);

            $campaignKey = $campaign !== '' ? $campaign : 'Unknown Campaign';
            if (!isset($grouped[$campaignKey])) {
                $grouped[$campaignKey] = [
                    'campaign' => $campaignKey,
                    'campaign_id' => $campaignId,
                    'objective' => $objective,
                    'status' => $status,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'spend' => 0.0,
                    'impressions' => 0,
                    'clicks' => 0,
                    'leads' => 0,
                    'conversion_value' => 0.0,
                ];
            }

            if ($grouped[$campaignKey]['objective'] === '' && $objective !== '') {
                $grouped[$campaignKey]['objective'] = $objective;
            }

            if ($grouped[$campaignKey]['campaign_id'] === '' && $campaignId !== '') {
                $grouped[$campaignKey]['campaign_id'] = $campaignId;
            }

            if ($grouped[$campaignKey]['status'] === '' && $status !== '') {
                $grouped[$campaignKey]['status'] = $status;
            }

            $grouped[$campaignKey]['spend'] += $spend;
            $grouped[$campaignKey]['impressions'] += $impressions;
            $grouped[$campaignKey]['clicks'] += $clicks;
            $grouped[$campaignKey]['leads'] += $leads;
            $grouped[$campaignKey]['conversion_value'] += $conversionValue;

            $startIso = MetricsCalculator::parseDate($startDate);
            if ($startIso !== null) {
                $currentStart = MetricsCalculator::parseDate($grouped[$campaignKey]['start_date']);
                if ($currentStart === null || $startIso < $currentStart) {
                    $grouped[$campaignKey]['start_date'] = $startIso;
                }
            }

            $endIso = MetricsCalculator::parseDate($endDate);
            if ($endIso !== null) {
                $currentEnd = MetricsCalculator::parseDate($grouped[$campaignKey]['end_date']);
                if ($currentEnd === null || $endIso > $currentEnd) {
                    $grouped[$campaignKey]['end_date'] = $endIso;
                }
            }

            $totals['spend'] += $spend;
            $totals['impressions'] += $impressions;
            $totals['clicks'] += $clicks;
            $totals['engagements'] += $engagements;
            $totals['leads'] += $leads;
            $totals['conversion_value'] += $conversionValue;

            $dateKey = MetricsCalculator::parseDate($this->value($row, ['Start Date (in UTC)', 'Start Date', 'Campaign Start Date']));
            if ($dateKey !== null) {
                if (!isset($daily[$dateKey])) {
                    $daily[$dateKey] = [
                        'spend' => 0.0,
                        'clicks' => 0,
                        'impressions' => 0,
                        'leads' => 0,
                        'conversion_value' => 0.0,
                    ];
                }
                $daily[$dateKey]['spend'] += $spend;
                $daily[$dateKey]['clicks'] += $clicks;
                $daily[$dateKey]['impressions'] += $impressions;
                $daily[$dateKey]['leads'] += $leads;
                $daily[$dateKey]['conversion_value'] += $conversionValue;
            }

            $objectiveKey = $objective !== '' ? $objective : 'Unspecified';
            if (!isset($objectives[$objectiveKey])) {
                $objectives[$objectiveKey] = 0.0;
            }
            $objectives[$objectiveKey] += $spend;
        }

        foreach ($grouped as $campaignData) {
            $ctr = MetricsCalculator::ctr($campaignData['clicks'], $campaignData['impressions']);
            $cpc = MetricsCalculator::cpc($campaignData['spend'], $campaignData['clicks']);
            $cpl = MetricsCalculator::cpl($campaignData['spend'], $campaignData['leads']);

            $tableRows[] = [
                'campaign' => $campaignData['campaign'],
                'campaign_id' => $campaignData['campaign_id'],
                'objective' => $campaignData['objective'],
                'status' => $campaignData['status'],
                'start_date' => $campaignData['start_date'],
                'end_date' => $campaignData['end_date'],
                'spend' => $campaignData['spend'],
                'impressions' => $campaignData['impressions'],
                'clicks' => $campaignData['clicks'],
                'ctr' => $ctr,
                'cpc' => $cpc,
                'leads' => $campaignData['leads'],
                'cpl' => $cpl,
                'roi' => $this->roiLogic($campaignData['objective'], $campaignData['leads']),
                'assessment' => $this->assessment($ctr, $cpl, $campaignData['leads'], $campaignData['spend']),
            ];
        }

        $summary = [
            'spend' => $totals['spend'],
            'impressions' => $totals['impressions'],
            'clicks' => $totals['clicks'],
            'engagements' => $totals['engagements'],
            'leads' => $totals['leads'],
            'ctr' => MetricsCalculator::ctr($totals['clicks'], $totals['impressions']),
            'cpc' => MetricsCalculator::cpc($totals['spend'], $totals['clicks']),
            'cpl' => MetricsCalculator::cpl($totals['spend'], $totals['leads']),
            'roi' => $hasConversionValue && $totals['spend'] > 0.0
                ? round($totals['conversion_value'] / $totals['spend'], 2)
                : null,
        ];

        $trend = $this->buildTrend($daily, $hasConversionValue);
        $objectiveBreakdown = $this->buildObjectiveBreakdown($objectives);

        app_log_debug('BACKEND', 'CampaignService', 'BuildReportComplete', 'Campaign report built.', [
            'campaigns' => count($grouped),
            'spend' => round($summary['spend'], 2),
            'leads' => $summary['leads'],
        ]);

        return [
            'summary' => $summary,
            'rows' => $tableRows,
            'trend' => $trend,
            'objectives' => $objectiveBreakdown,
        ];
    }

    private function buildTrend(array $daily, bool $hasConversionValue): array
    {
        if (empty($daily)) {
            return [
                'labels' => [],
                'spend' => [],
                'impressions' => [],
                'clicks' => [],
                'ctr' => [],
                'leads' => [],
                'cpl' => [],
                'conversion_rate' => [],
                'roi' => [],
            ];
        }

        ksort($daily);
        $labels = [];
        $spend = [];
        $impressions = [];
        $clicks = [];
        $ctr = [];
        $leads = [];
        $cpl = [];
        $conversionRate = [];
        $roi = [];

        foreach ($daily as $date => $values) {
            $labels[] = $date;
            $spend[] = round($values['spend'], 2);
            $impressions[] = $values['impressions'];
            $clicks[] = $values['clicks'];
            $ctr[] = round(MetricsCalculator::ctr($values['clicks'], $values['impressions']), 2);
            $leads[] = $values['leads'];
            $dailyCpl = MetricsCalculator::cpl($values['spend'], $values['leads']);
            $cpl[] = $dailyCpl !== null ? round($dailyCpl, 2) : null;
            $conversionRate[] = round(MetricsCalculator::safeDivide($values['leads'], $values['clicks']) * 100.0, 2);
            if (!$hasConversionValue) {
                $roi[] = null;
            } elseif ($values['spend'] > 0.0) {
                $roi[] = round($values['conversion_value'] / $values['spend'], 2);
            } else {
                $roi[] = 0.0;
            }
        }

        return [
            'labels' => $labels,
            'spend' => $spend,
            'impressions' => $impressions,
            'clicks' => $clicks,
            'ctr' => $ctr,
            'leads' => $leads,
            'cpl' => $cpl,
            'conversion_rate' => $conversionRate,
            'roi' => $roi,
        ];
    }

    private function buildObjectiveBreakdown(array $objectives): array
    {
        if (empty($objectives)) {
            return ['labels' => [], 'values' => []];
        }

        arsort($objectives);
        $labels = [];
        $values = [];
        foreach ($objectives as $objective => $value) {
            $labels[] = $objective;
            $values[] = round($value, 2);
        }

        return ['labels' => $labels, 'values' => $values];
    }

    private function roiLogic(string $objective, int $leads): string
    {
        if ($leads <= 0) {
            return 'Not measurable';
        }

        $objectiveLower = strtolower($objective);
        if (strpos($objectiveLower, 'awareness') !== false || strpos($objectiveLower, 'video views') !== false) {
            return 'Awareness only';
        }

        return 'Needs revenue input';
    }

    private function assessment(float $ctr, ?float $cpl, int $leads, float $spend): string
    {
        if ($spend <= 0.0) {
            return 'No spend recorded yet.';
        }

        if ($leads > 0 && $cpl !== null && $cpl <= 50.0) {
            return 'Efficient lead cost and positive signal.';
        }

        if ($ctr < 0.5) {
            return 'Low engagement; review creative and targeting.';
        }

        if ($ctr >= 1.0 && $leads === 0) {
            return 'Good engagement but no leads; check landing flow.';
        }

        return 'Steady performance; monitor for scale.';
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
