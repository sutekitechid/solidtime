<?php

declare(strict_types=1);

namespace App\Service\ReportExport;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\File;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use League\Csv\CannotInsertRecord;
use League\Csv\Exception;
use League\Csv\UnavailableStream;
use League\Csv\Writer;
use LogicException;
use Spatie\TemporaryDirectory\TemporaryDirectory;

/**
 * @template T of Model
 */
abstract class CsvExport
{
    private string $disk;

    private string $filename;

    private int $chunk;

    /**
     * @var string[]
     */
    public const array HEADER = [];

    /**
     * @var Builder<T>
     */
    private Builder $builder;

    private string $folderPath;

    protected const string CARBON_FORMAT = 'Y-m-d\TH:i:sP';

    /**
     * @param  Builder<T>  $builder
     */
    public function __construct(string $disk, string $folderPath, string $filename, Builder $builder, int $chunk)
    {

        $this->disk = $disk;
        $this->filename = $filename;
        $this->chunk = $chunk;
        $this->builder = $builder;
        $this->folderPath = $folderPath;
    }

    /**
     * @param  T  $model
     * @return array<string, string|float|Carbon|null>
     */
    abstract public function mapRow(Model $model): array;

    /**
     * Additional rows that are appended after the query results.
     *
     * @return array<int, array<string, string|float|Carbon|null>>
     */
    protected function extraRows(): array
    {
        return [];
    }

    /**
     * Sort value used to merge extra rows into the descending query stream.
     * Return null (default) to append extra rows after all query results.
     *
     * @param  array<string, string|float|Carbon|null>  $row
     */
    protected function extraRowSortValue(array $row): ?Carbon
    {
        return null;
    }

    /**
     * Sort value of a query model, in the same descending order as the query.
     * Must be implemented together with extraRowSortValue() to merge extra
     * rows into the stream instead of appending them at the end.
     *
     * @param  T  $model
     */
    protected function rowSortValue(Model $model): ?Carbon
    {
        return null;
    }

    /**
     * @throws CannotInsertRecord
     * @throws Exception
     * @throws UnavailableStream
     */
    public function export(): void
    {
        $tempDirectory = TemporaryDirectory::make();
        $writer = Writer::createFromPath($tempDirectory->path($this->filename), 'w+');
        $writer->setDelimiter(',');
        $writer->setEnclosure('"');
        $writer->setEscape('');
        $writer->insertOne(static::HEADER);

        $writeRow = function (array $data) use ($writer): void {
            $row = $this->convertRow($data);
            $this->validateRow($row);

            $writer->insertOne(array_values($row));
        };

        /** @var array<int, array{sort: Carbon|null, row: array<string, string|float|Carbon|null>}> $extraRows */
        $extraRows = array_map(
            fn (array $data): array => ['sort' => $this->extraRowSortValue($data), 'row' => $data],
            $this->extraRows()
        );
        $mergeExtraRows = $extraRows !== [] && array_reduce($extraRows, fn (bool $carry, array $extra): bool => $carry && $extra['sort'] !== null, true);
        if ($mergeExtraRows) {
            usort($extraRows, function (array $a, array $b): int {
                if ($a['sort']->equalTo($b['sort'])) {
                    return 0;
                }

                return $a['sort'] > $b['sort'] ? -1 : 1;
            });
        }
        $extraIndex = 0;
        $extraCount = count($extraRows);

        $this->builder->chunk($this->chunk, function (Collection $models) use ($writer, $writeRow, $extraRows, $mergeExtraRows, &$extraIndex, $extraCount): void {
            /** @var T $model */
            foreach ($models as $model) {
                if ($mergeExtraRows) {
                    $modelSort = $this->rowSortValue($model);
                    while ($extraIndex < $extraCount && $modelSort !== null && $extraRows[$extraIndex]['sort'] >= $modelSort) {
                        $writeRow($extraRows[$extraIndex]['row']);
                        $extraIndex++;
                    }
                }

                $row = $this->convertRow($this->mapRow($model));
                $this->validateRow($row);

                $writer->insertOne(array_values($row));
            }
        });

        for (; $extraIndex < $extraCount; $extraIndex++) {
            $writeRow($extraRows[$extraIndex]['row']);
        }

        Storage::disk($this->disk)->putFileAs($this->folderPath, new File($tempDirectory->path($this->filename)), $this->filename);
        $tempDirectory->delete();
    }

    /**
     * @param  array<string, string|float|Carbon|null>  $data
     * @return array<string, string>
     */
    protected function convertRow(array $data): array
    {
        $convertedRow = [];
        foreach ($data as $key => $value) {
            if ($value instanceof Carbon) {
                $convertedRow[$key] = $value->format(static::CARBON_FORMAT);
            } elseif (is_float($value)) {
                $convertedRow[$key] = (string) $value;
            } elseif ($value === null) {
                $convertedRow[$key] = '';
            } else {
                $convertedRow[$key] = $value;
            }
        }

        return $convertedRow;
    }

    /**
     * @param  array<string, string>  $row
     */
    protected function validateRow(array $row): void
    {
        if (array_keys($row) !== static::HEADER) {
            throw new LogicException('Invalid row');
        }
    }
}
