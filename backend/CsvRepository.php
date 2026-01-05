<?php

class CsvRepository
{
    private string $storagePath;

    public function __construct(string $storagePath)
    {
        $this->storagePath = rtrim($storagePath, DIRECTORY_SEPARATOR);
    }

    public function getPath(string $type): string
    {
        switch ($type) {
            case 'campaign':
                return $this->storagePath . DIRECTORY_SEPARATOR . 'campaign.csv';
            case 'creative':
                return $this->storagePath . DIRECTORY_SEPARATOR . 'creative.csv';
            case 'demographics':
                return $this->storagePath . DIRECTORY_SEPARATOR . 'demographics.csv';
            default:
                throw new InvalidArgumentException('Unknown CSV type.');
        }
    }

    public function hasCsv(string $type): bool
    {
        $path = $this->getPath($type);
        return is_file($path) && filesize($path) > 0;
    }

    public function getMeta(string $type): array
    {
        $path = $this->getPath($type);
        if (!is_file($path)) {
            return [
                'available' => false,
                'last_modified' => null,
                'size' => 0,
            ];
        }

        return [
            'available' => true,
            'last_modified' => date('Y-m-d H:i:s', filemtime($path)),
            'size' => filesize($path),
        ];
    }

    public function loadCampaign(): array
    {
        $rows = $this->parseFile('campaign');
        return $this->mapRowsToHeaders($rows, ['Campaign Name', 'Campaign Objective', 'Campaign Status']);
    }

    public function loadCreative(): array
    {
        $rows = $this->parseFile('creative');
        return $this->mapRowsToHeaders($rows, ['Creative Name', 'Ad Headline', 'Campaign Name']);
    }

    public function loadDemographics(): array
    {
        return $this->parseFile('demographics');
    }

    public function loadDemographicsRaw(): string
    {
        return $this->loadRaw('demographics');
    }

    public function loadRaw(string $type): string
    {
        return $this->readRaw($type);
    }

    private function parseFile(string $type): array
    {
        $path = $this->getPath($type);
        if (!is_file($path)) {
            app_log_debug('BACKEND', 'CsvRepository', 'CsvMissing', 'CSV file missing.', [
                'type' => $type,
                'file' => basename($path),
            ]);
            return [];
        }

        $content = file_get_contents($path);
        if ($content === false) {
            app_log_error('BACKEND', 'CsvRepository', 'CsvReadFailed', 'Failed to read CSV file.', [
                'type' => $type,
                'file' => basename($path),
            ]);
            return [];
        }

        $content = $this->normalizeEncoding($content);

        $rows = $this->parseDelimited($content, "\t");
        app_log_debug('BACKEND', 'CsvRepository', 'CsvLoaded', 'CSV loaded.', [
            'type' => $type,
            'rows' => count($rows),
        ]);

        return $rows;
    }

    private function readRaw(string $type): string
    {
        $path = $this->getPath($type);
        if (!is_file($path)) {
            app_log_debug('BACKEND', 'CsvRepository', 'CsvMissing', 'CSV file missing.', [
                'type' => $type,
                'file' => basename($path),
            ]);
            return '';
        }

        $content = file_get_contents($path);
        if ($content === false) {
            app_log_error('BACKEND', 'CsvRepository', 'CsvReadFailed', 'Failed to read CSV file.', [
                'type' => $type,
                'file' => basename($path),
            ]);
            return '';
        }

        $content = $this->normalizeEncoding($content);
        app_log_debug('BACKEND', 'CsvRepository', 'CsvRawLoaded', 'CSV raw content loaded.', [
            'type' => $type,
            'bytes' => strlen($content),
        ]);

        return $content;
    }

    private function mapRowsToHeaders(array $rows, array $headerHints): array
    {
        if (empty($rows)) {
            return [];
        }

        $headerIndex = $this->findHeaderRowIndex($rows, $headerHints);
        if ($headerIndex === null) {
            return [];
        }

        $headers = $rows[$headerIndex];
        $dataRows = array_slice($rows, $headerIndex + 1);
        $mapped = [];

        foreach ($dataRows as $row) {
            if ($this->isRowEmpty($row)) {
                continue;
            }

            $assoc = [];
            foreach ($headers as $index => $header) {
                $header = trim((string) $header);
                if ($header === '') {
                    continue;
                }
                $assoc[$header] = $row[$index] ?? '';
            }

            if (!empty($assoc)) {
                $mapped[] = $assoc;
            }
        }

        return $mapped;
    }

    private function findHeaderRowIndex(array $rows, array $headerHints): ?int
    {
        foreach ($rows as $index => $row) {
            $rowText = implode(' ', $row);
            foreach ($headerHints as $hint) {
                if (stripos($rowText, $hint) !== false) {
                    return $index;
                }
            }
        }

        return null;
    }

    private function parseDelimited(string $content, string $delimiter): array
    {
        $rows = [];
        $row = [];
        $field = '';
        $inQuotes = false;
        $length = strlen($content);

        for ($i = 0; $i < $length; $i++) {
            $char = $content[$i];

            if ($inQuotes) {
                if ($char === '"') {
                    $next = $i + 1 < $length ? $content[$i + 1] : '';
                    if ($next === '"') {
                        $field .= '"';
                        $i++;
                    } else {
                        $inQuotes = false;
                    }
                } else {
                    $field .= $char;
                }
                continue;
            }

            if ($char === '"') {
                $inQuotes = true;
                continue;
            }

            if ($char === $delimiter) {
                $row[] = $field;
                $field = '';
                continue;
            }

            if ($char === "\n") {
                $row[] = $field;
                $rows[] = $row;
                $row = [];
                $field = '';
                continue;
            }

            if ($char === "\r") {
                continue;
            }

            $field .= $char;
        }

        if ($field !== '' || !empty($row)) {
            $row[] = $field;
            $rows[] = $row;
        }

        return $rows;
    }

    private function normalizeEncoding(string $content): string
    {
        if ($content === '') {
            return $content;
        }

        $bom3 = substr($content, 0, 3);
        if ($bom3 === "\xEF\xBB\xBF") {
            return substr($content, 3);
        }

        $bom2 = substr($content, 0, 2);
        if ($bom2 === "\xFF\xFE") {
            $content = substr($content, 2);
            return $this->convertEncoding($content, 'UTF-16LE');
        }

        if ($bom2 === "\xFE\xFF") {
            $content = substr($content, 2);
            return $this->convertEncoding($content, 'UTF-16BE');
        }

        return $content;
    }

    private function convertEncoding(string $content, string $sourceEncoding): string
    {
        if (function_exists('mb_convert_encoding')) {
            return mb_convert_encoding($content, 'UTF-8', $sourceEncoding);
        }

        if (function_exists('iconv')) {
            $converted = iconv($sourceEncoding, 'UTF-8//IGNORE', $content);
            if ($converted !== false) {
                return $converted;
            }
        }

        return $content;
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
