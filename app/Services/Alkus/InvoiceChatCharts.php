<?php

namespace App\Services\Alkus;

use Illuminate\Support\Facades\Validator;

class InvoiceChatCharts
{
    private const TYPES = ['bar', 'line', 'area', 'doughnut', 'stacked'];
    private const MAX_CHARTS = 2;
    private const MAX_POINTS = 24;
    private const MAX_SERIES = 4;

    public static function schema(): array
    {
        $string = ['type' => 'string'];

        return self::listOf(self::object([
            'type' => ['type' => 'string', 'enum' => self::TYPES],
            'title' => $string,
            'unit' => ['type' => 'string', 'description' => 'Zajednička jedinica, npr. KM ili faktura. Prazno ako nije potrebna.'],
            'labels' => self::listOf($string, self::MAX_POINTS, 2),
            'series' => self::listOf(self::object([
                'name' => $string,
                'values' => self::listOf(['type' => ['number', 'null']], self::MAX_POINTS, 2),
            ]), self::MAX_SERIES, 1),
        ]), self::MAX_CHARTS);
    }

    public static function validated(mixed $charts): array
    {
        if (!is_array($charts) || !array_is_list($charts)) {
            return [];
        }

        $result = [];
        foreach (array_slice($charts, 0, self::MAX_CHARTS) as $chart) {
            $validator = Validator::make(['chart' => $chart], [
                'chart' => 'required|array:type,title,unit,labels,series',
                'chart.type' => 'required|in:'.implode(',', self::TYPES),
                'chart.title' => 'required|string|max:120',
                'chart.unit' => 'present|string|max:32',
                'chart.labels' => 'required|array|min:2|max:'.self::MAX_POINTS,
                'chart.labels.*' => 'required|string|max:80',
                'chart.series' => 'required|array|min:1|max:'.self::MAX_SERIES,
                'chart.series.*' => 'required|array:name,values',
                'chart.series.*.name' => 'required|string|max:80',
                'chart.series.*.values' => 'required|array|min:2|max:'.self::MAX_POINTS,
            ]);
            if ($validator->fails()) {
                continue;
            }

            $chart = $validator->validated()['chart'];
            if (!array_is_list($chart['labels']) || !array_is_list($chart['series'])) {
                continue;
            }
            $pointCount = count($chart['labels']);
            $reportedPoints = [];
            foreach ($chart['series'] as $series) {
                if (!array_is_list($series['values']) || count($series['values']) !== $pointCount) {
                    continue 2;
                }
                foreach ($series['values'] as $index => $value) {
                    if ($value === null) {
                        continue;
                    }
                    if ((!is_int($value) && !is_float($value)) || !is_finite($value)) {
                        continue 3;
                    }
                    $reportedPoints[$index] = true;
                }
            }
            if (count($reportedPoints) < 2 || ($chart['type'] === 'stacked' && count($chart['series']) < 2)) {
                continue;
            }
            if ($chart['type'] === 'doughnut') {
                $values = $chart['series'][0]['values'];
                if (count($chart['series']) !== 1 || $pointCount > 8 || in_array(null, $values, true)
                    || min($values) < 0 || count(array_filter($values, fn ($value) => $value > 0)) < 2) {
                    continue;
                }
            }

            $result[] = $chart;
        }

        return $result;
    }

    private static function listOf(array $items, int $max, int $min = 0): array
    {
        return ['type' => 'array', 'minItems' => $min, 'maxItems' => $max, 'items' => $items];
    }

    private static function object(array $properties): array
    {
        return ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties), 'additionalProperties' => false];
    }
}
