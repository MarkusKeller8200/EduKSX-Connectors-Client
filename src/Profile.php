<?php

declare(strict_types=1);

namespace EduKSX\ConnectorsClient;

use InvalidArgumentException;

/**
 * Ein Profil aus EduKSX-Architektur (`spec/v1/connector-profile-<name>.schema.json`): Operationen mit Methode, Pfad,
 * Probelauf und Fehlercode je HTTP-Status. Die Dateien liegen unverändert unter `resources/spec`.
 */
final readonly class Profile
{
    /**
     * @param  array<string, string>  $headers
     * @param  array<string, array{method: string, path: string, effect: string, dry_run: bool, errors: array<string, string>}>  $operations
     */
    private function __construct(
        public string $name,
        public string $version,
        public string $api,
        public string $contract,
        public array $headers,
        public string $defaultError,
        private array $operations,
    ) {}

    public static function load(string $name): self
    {
        if (preg_match('/^[a-z][a-z0-9-]{1,60}$/', $name) !== 1) {
            throw new InvalidArgumentException('Ungültiger Name eines Profils.');
        }
        $datei = dirname(__DIR__).'/resources/spec/connector-profile-'.$name.'.schema.json';
        if (! is_file($datei)) {
            throw new InvalidArgumentException('Profil nicht vorhanden: '.$name);
        }
        $schema = json_decode((string) file_get_contents($datei), true, 64, JSON_THROW_ON_ERROR);
        $p = $schema['x-eduksx-profile'];
        $ops = [];
        foreach ($p['operations'] as $op) {
            $ops[$op['key']] = [
                'method' => $op['method'], 'path' => $op['path'], 'effect' => $op['effect'],
                'dry_run' => (bool) $op['dry_run'], 'errors' => $op['errors'],
            ];
        }

        return new self($p['name'], $p['version'], $p['api'], $p['contract'], $p['headers'], $p['default_error'], $ops);
    }

    /** @return list<string> */
    public function operations(): array
    {
        return array_keys($this->operations);
    }

    public function method(string $operation): string
    {
        return $this->operation($operation)['method'];
    }

    public function supportsDryRun(string $operation): bool
    {
        return $this->operation($operation)['dry_run'];
    }

    /** @param array<string, int|string> $params */
    public function path(string $operation, array $params = []): string
    {
        $path = $this->operation($operation)['path'];
        foreach ($params as $name => $value) {
            $path = str_replace('{'.$name.'}', rawurlencode((string) $value), $path);
        }
        if (str_contains($path, '{')) {
            throw new InvalidArgumentException('Pfadparameter fehlt für '.$operation.'.');
        }

        return $path;
    }

    public function errorCode(string $operation, int $status): string
    {
        return $this->operation($operation)['errors'][(string) $status] ?? $this->defaultError;
    }

    /** @return array{method: string, path: string, effect: string, dry_run: bool, errors: array<string, string>} */
    private function operation(string $key): array
    {
        return $this->operations[$key] ?? throw new InvalidArgumentException('Unbekannte Operation: '.$key);
    }
}
