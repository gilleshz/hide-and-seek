<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\SiriService;

final readonly class SiriProfile
{
    /**
     * @param array<string, string> $authHeaders
     * @param array<string, string> $query
     * @param list<string> $aliases
     * @param list<string> $cities
     */
    public function __construct(
        public string $key,
        public string $label,
        public SiriService $service,
        public string $endpoint,
        public array $authHeaders,
        public bool $available,
        public ?string $stopRefTemplate = null,
        public ?string $lineRefTemplate = null,
        public array $query = [],
        public array $aliases = [],
        public array $cities = [],
        public bool $cityOptional = false,
        public ?string $alertsEndpoint = null,
        public ?string $areaRefTemplate = null,
        public ?string $stationStopPattern = null,
        public ?string $modeStopPattern = null,
    ) {
    }

    public function stopRef(string $ref): ?string
    {
        return $this->applyTemplate($this->stopRefTemplate, $ref);
    }

    public function areaRef(string $ref): ?string
    {
        return $this->applyTemplate($this->areaRefTemplate, $ref);
    }

    /** A stop id naming an area that covers every platform of the station. */
    public function isStationStop(string $ref): bool
    {
        return $this->stationStopPattern !== null && preg_match($this->stationStopPattern, trim($ref)) === 1;
    }

    /** A stop id naming an area that covers the platforms of one mode. */
    public function isModeStop(string $ref): bool
    {
        return $this->modeStopPattern !== null && preg_match($this->modeStopPattern, trim($ref)) === 1;
    }

    public function lineRef(string $ref): ?string
    {
        return $this->applyTemplate($this->lineRefTemplate, $ref);
    }

    private function applyTemplate(?string $template, string $ref): ?string
    {
        if ($template === null) {
            return null;
        }
        $code = SiriRef::code($ref);
        $number = ltrim($code, '0') ?: $code;

        return str_replace(['{id}', '{code}', '{number}'], [trim($ref), $code, $number], $template);
    }
}
