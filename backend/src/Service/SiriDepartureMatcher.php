<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Matches SIRI visits to scheduled departures without relying on GTFS trip ids: a visit fits when
 * its line and stop codes agree and either its trip ref is the trip's or its aimed time is close
 * to the scheduled one. A visit with neither is never guessed onto a trip, and a trip whose visit
 * carries no expected time has no live time. A destination name or mission code disambiguates
 * merged stations and directions; outside them a stop sequence is enough, and a signal-less visit
 * is rejected at a merged station rather than guessed.
 */
final readonly class SiriDepartureMatcher
{
    private const int AIM_TOLERANCE_SECONDS = 180;

    /**
     * @param array{
     *     lineCodes: list<string>,
     *     stopCodes: list<string>,
     *     scheduledAt: int,
     *     tripRef: string,
     *     seq: int,
     *     headsign: string,
     *     strict: bool
     * } $candidate
     * @param list<SiriVisit> $visits
     */
    public function match(array $candidate, array $visits): ?int
    {
        $tripRef = SiriRef::normalized($candidate['tripRef']);

        $best = null;
        $bestDelta = PHP_INT_MAX;
        $bestExact = false;
        foreach ($visits as $visit) {
            if (!$this->serves($visit, $candidate)) {
                continue;
            }
            // An exact trip ref is conclusive even when the aimed time drifted beyond the window
            // (a delayed trip, or an expected-only feed such as CTS where aimed stands in for it).
            $exact = $tripRef !== '' && $visit->tripRef !== null
                && SiriRef::normalized($visit->tripRef) === $tripRef;
            $delta = abs($visit->aimedAt - $candidate['scheduledAt']);
            $timed = $visit->hasAimedTime && $delta <= self::AIM_TOLERANCE_SECONDS;
            if (!$exact && (!$timed || !$this->isDisambiguated($visit, $candidate))) {
                continue;
            }
            if ($best === null || ($exact && !$bestExact) || ($exact === $bestExact && $delta < $bestDelta)) {
                $best = $visit;
                $bestDelta = $delta;
                $bestExact = $exact;
            }
        }

        return $best?->expectedAt;
    }

    /**
     * Whether a visit with no aimed time belongs to the candidate's line and direction. Such a
     * visit can be listed as a live time but never pinned to a scheduled trip by proximity.
     *
     * @param array{
     *     lineCodes: list<string>,
     *     stopCodes: list<string>,
     *     seq: int,
     *     headsign: string,
     *     strict: bool
     * } $candidate
     */
    public function isUntimedVisitFor(array $candidate, SiriVisit $visit): bool
    {
        return !$visit->hasAimedTime
            && $this->serves($visit, $candidate)
            && $this->isDisambiguated($visit, $candidate);
    }

    /**
     * @param array{lineCodes: list<string>, stopCodes: list<string>} $candidate
     */
    private function serves(SiriVisit $visit, array $candidate): bool
    {
        return !$visit->cancelled
            && isset($this->normalizeAll($candidate['lineCodes'])[SiriRef::normalized($visit->lineCode)])
            && isset($this->normalizeAll($candidate['stopCodes'])[SiriRef::normalized($visit->stopCode)]);
    }

    /**
     * @param array{seq: int, headsign: string, strict: bool} $candidate
     */
    private function isDisambiguated(SiriVisit $visit, array $candidate): bool
    {
        $signed = $this->hasText($visit->destination) || $this->hasText($visit->mission);
        if ($signed && trim($candidate['headsign']) !== '') {
            // RER headsigns are mission codes rather than terminus names.
            return $this->normalizeText((string) $visit->mission) === $this->normalizeText($candidate['headsign'])
                || $this->destinationMatches((string) $visit->destination, $candidate['headsign']);
        }
        if ($candidate['strict']) {
            return false;
        }
        if ($visit->stopSequence !== null && $candidate['seq'] > 0) {
            return $visit->stopSequence === $candidate['seq'];
        }

        return true;
    }

    private function destinationMatches(string $destination, string $headsign): bool
    {
        $left = $this->normalizeText($destination);
        $right = $this->normalizeText($headsign);

        return $left !== '' && $right !== ''
            && (str_contains(' ' . $left . ' ', ' ' . $right . ' ')
                || str_contains(' ' . $right . ' ', ' ' . $left . ' '));
    }

    private function normalizeText(string $value): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        $lower = strtolower($ascii === false ? $value : $ascii);
        $parts = preg_split('/[^a-z0-9]+/', $lower, -1, PREG_SPLIT_NO_EMPTY);

        return is_array($parts) ? implode(' ', $parts) : '';
    }

    private function hasText(?string $value): bool
    {
        return $value !== null && trim($value) !== '';
    }

    /**
     * @param list<string> $refs
     *
     * @return array<string, true>
     */
    private function normalizeAll(array $refs): array
    {
        $normalized = [];
        foreach ($refs as $ref) {
            $code = SiriRef::normalized($ref);
            if ($code !== '') {
                $normalized[$code] = true;
            }
        }

        return $normalized;
    }
}
