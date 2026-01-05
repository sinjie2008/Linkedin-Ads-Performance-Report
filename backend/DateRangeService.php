<?php

class DateRangeService
{
    public function detectRange(array $rows, array $candidateColumns): array
    {
        $min = null;
        $max = null;
        $column = $this->findDateColumn($rows, $candidateColumns);

        if ($column === null) {
            return ['min' => null, 'max' => null, 'column' => null];
        }

        foreach ($rows as $row) {
            if (!isset($row[$column])) {
                continue;
            }

            $date = MetricsCalculator::parseDate($row[$column]);
            if ($date === null) {
                continue;
            }

            if ($min === null || $date < $min) {
                $min = $date;
            }
            if ($max === null || $date > $max) {
                $max = $date;
            }
        }

        return ['min' => $min, 'max' => $max, 'column' => $column];
    }

    public function detectReportRangeFromRaw(string $raw): array
    {
        if (trim($raw) === '') {
            return ['min' => null, 'max' => null];
        }

        $lines = preg_split('/\r?\n/', $raw);
        $min = null;
        $max = null;

        foreach ($lines as $line) {
            $trimmed = trim((string) $line);
            if ($trimmed === '') {
                continue;
            }

            $trimmed = trim($trimmed, "\"' ");

            if ($min === null && preg_match('/^Report Start:\s*(.+)$/i', $trimmed, $matches)) {
                $min = MetricsCalculator::parseDate($matches[1]);
            } elseif ($max === null && preg_match('/^Report End:\s*(.+)$/i', $trimmed, $matches)) {
                $max = MetricsCalculator::parseDate($matches[1]);
            }

            if ($min !== null && $max !== null) {
                break;
            }
        }

        return ['min' => $min, 'max' => $max];
    }

    private function findDateColumn(array $rows, array $candidateColumns): ?string
    {
        if (empty($rows)) {
            return null;
        }

        $sample = $rows[0];
        foreach ($candidateColumns as $column) {
            if (array_key_exists($column, $sample)) {
                return $column;
            }
        }

        return null;
    }
}
