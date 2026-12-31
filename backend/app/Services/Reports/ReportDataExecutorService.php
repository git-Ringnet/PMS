<?php

namespace App\Services\Reports;

use App\Models\ReportDataSource;
use DateTimeInterface;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

class ReportDataExecutorService
{
    public function __construct(private readonly ReportProcedureCatalogService $catalog) {}

    public function executeSource(ReportDataSource $source, array $parameters, ?string $connectionName = null): array
    {
        if (! $source->is_active) {
            throw new InvalidArgumentException('Report data source is inactive.');
        }

        if ($source->source_type !== 'procedure') {
            throw new InvalidArgumentException('Unsupported report data source type.');
        }

        $schema = $source->parameter_schema ?? [];
        $samples = is_array($source->sample_parameters) ? $source->sample_parameters : [];
        foreach ($schema as $definition) {
            if (! is_array($definition)) {
                continue;
            }
            $name = (string) ($definition['name'] ?? '');
            if ($name !== '' && ($definition['required'] ?? true) === false && ! array_key_exists($name, $parameters)) {
                $parameters[$name] = array_key_exists($name, $samples) ? $samples[$name] : null;
            }
        }

        return $this->executeProcedure(
            $source->object_name,
            $schema,
            $parameters,
            $source->max_rows,
            $connectionName
        );
    }

    public function executeProcedure(
        string $objectName,
        array $parameterSchema,
        array $parameters,
        ?int $maxRows = null,
        ?string $connectionName = null
    ): array {
        $this->catalog->assertIdentifier($objectName);
        [$placeholders, $bindings] = $this->prepareBindings($parameterSchema, $parameters);
        $maxRows = $this->normalizeMaxRows($maxRows);
        $quotedName = '`'.str_replace('`', '``', $objectName).'`';
        $sql = 'CALL '.$quotedName.'('.implode(', ', $placeholders).')';
        $statement = null;

        try {
            $statement = $this->connection($connectionName)->getPdo()->prepare($sql);
            $statement->execute($bindings);
            $rows = [];
            $truncated = false;

            do {
                if ($statement->columnCount() === 0) {
                    continue;
                }

                while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
                    if (count($rows) >= $maxRows) {
                        $truncated = true;
                        break 2;
                    }
                    $rows[] = $row;
                }

                // MVP intentionally exposes only the first tabular result set.
                break;
            } while ($statement->nextRowset());

            $fields = $this->discoverFields($rows, $statement);

            return [
                'parameters' => $parameters,
                'rows' => $rows,
                'summary' => [
                    'row_count' => count($rows),
                    'truncated' => $truncated,
                ],
                'fields' => $fields,
            ];
        } catch (Throwable $exception) {
            report($exception);
            if ($exception instanceof \PDOException || $exception instanceof \Illuminate\Database\QueryException) {
                $sqlState = (string) $exception->getCode();
                $driverCode = (int) ($exception->errorInfo[1] ?? 0);
                if ($sqlState === '45000') {
                    $message = $exception->errorInfo[2] ?? '';
                    if (is_string($message) && trim($message) !== '') {
                        throw new RuntimeException(trim($message), 0, $exception);
                    }
                }
                if ($driverCode === 1406) {
                    throw new InvalidArgumentException('Tham số báo cáo vượt quá độ dài cho phép.', 0, $exception);
                }
                if ($driverCode === 1264) {
                    throw new InvalidArgumentException('Tham số báo cáo nằm ngoài giới hạn số cho phép.', 0, $exception);
                }
            }
            throw new RuntimeException('Unable to execute the report stored procedure.', 0, $exception);
        } finally {
            if ($statement) {
                try {
                    while ($statement->nextRowset()) {
                        // Drain MySQL result sets so the connection remains reusable.
                    }
                    $statement->closeCursor();
                } catch (Throwable) {
                    // The original execution error is more useful than a cursor cleanup error.
                }
            }
        }
    }

    private function prepareBindings(array $schema, array $parameters): array
    {
        $placeholders = [];
        $bindings = [];

        foreach ($schema as $definition) {
            $name = (string) ($definition['name'] ?? '');
            $mode = strtoupper((string) ($definition['mode'] ?? 'IN'));
            if ($name === '' || $mode !== 'IN') {
                throw new InvalidArgumentException('Only named IN parameters are supported in report procedures.');
            }
            if (! array_key_exists($name, $parameters)) {
                throw new InvalidArgumentException("Missing report parameter: {$name}.");
            }

            $placeholders[] = '?';
            $bindings[] = $this->castValue($parameters[$name], (string) ($definition['data_type'] ?? 'varchar'));
        }

        return [$placeholders, $bindings];
    }

    private function castValue(mixed $value, string $type): mixed
    {
        if ($value === null || $value === '') {
            return $value === '' ? null : $value;
        }
        if (is_array($value)) {
            $value = $this->normalizeArrayParameter($value);
        }
        if ($value === null) {
            return null;
        }
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        return match (strtolower($type)) {
            'tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint' => filter_var($value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE)
                ?? throw new InvalidArgumentException('Invalid integer report parameter.'),
            'decimal', 'numeric', 'float', 'double', 'real' => is_numeric($value)
                ? (string) $value
                : throw new InvalidArgumentException('Invalid numeric report parameter.'),
            default => (string) $value,
        };
    }

    private function normalizeArrayParameter(array $value): ?string
    {
        $values = [];

        foreach ($value as $item) {
            if ($item === null || $item === '') {
                continue;
            }
            if (! is_scalar($item)) {
                throw new InvalidArgumentException('Report parameter arrays must contain only scalar values.');
            }

            $values[] = (string) $item;
        }

        return $values === [] ? null : implode(',', $values);
    }

    private function discoverFields(array $rows, $statement): array
    {
        if ($rows !== []) {
            $sample = $rows[0];

            return array_map(static function (string $name) use ($sample) {
                $value = $sample[$name] ?? null;

                return [
                    'name' => $name,
                    'type' => match (true) {
                        is_int($value) => 'integer',
                        is_float($value) => 'number',
                        is_bool($value) => 'boolean',
                        default => 'string',
                    },
                    'nullable' => $value === null,
                ];
            }, array_keys($sample));
        }

        $fields = [];
        for ($index = 0; $index < $statement->columnCount(); $index++) {
            $meta = $statement->getColumnMeta($index) ?: [];
            $fields[] = [
                'name' => $meta['name'] ?? "column_{$index}",
                'type' => strtolower((string) ($meta['native_type'] ?? 'string')),
                'nullable' => true,
            ];
        }

        return $fields;
    }

    private function normalizeMaxRows(?int $maxRows): int
    {
        $default = max(1, (int) config('reporting.default_max_rows', 1000));
        $maximum = max($default, (int) config('reporting.maximum_max_rows', 5000));

        return min(max(1, $maxRows ?? $default), $maximum);
    }

    private function connection(?string $connectionName = null): Connection
    {
        $connection = DB::connection($connectionName);
        if ($connection->getDriverName() !== 'mysql') {
            throw new RuntimeException('Stored procedure reports require a MySQL branch connection.');
        }

        return $connection;
    }
}
