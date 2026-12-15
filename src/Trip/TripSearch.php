<?php

namespace App\Trip;

/**
 * Une recherche de trajet : d'où, vers où, et quand.
 */
final readonly class TripSearch
{
    public const NOW = 'maintenant';

    public const LEAVE_AT = 'partir';

    public const ARRIVE_BY = 'arriver';

    public const MODES = [self::NOW => 'Maintenant', self::LEAVE_AT => 'Partir à', self::ARRIVE_BY => 'Arriver à'];

    private const FORMAT = 'Y-m-d\TH:i';

    private const MAX_DAYS = 14;

    private function __construct(
        public Place $from,
        public Place $to,
        public string $mode,
        public \DateTimeImmutable $time,
    ) {
    }

    // Une heure passée, trop lointaine ou illisible devient « maintenant ».
    public static function create(Place $from, Place $to, string $mode = self::NOW, string $time = '', ?\DateTimeImmutable $now = null): self
    {
        $now ??= new \DateTimeImmutable();
        $date = \DateTimeImmutable::createFromFormat('!' . self::FORMAT, $time, $now->getTimezone());

        if (!isset(self::MODES[$mode]) || $mode === self::NOW || !$date || $date <= $now || $date > $now->modify('+' . self::MAX_DAYS . ' days')) {
            return new self($from, $to, self::NOW, $now);
        }

        return new self($from, $to, $mode, $date);
    }

    public function isArrival(): bool
    {
        return $this->mode === self::ARRIVE_BY;
    }

    public function getTimeValue(): string
    {
        return $this->time->format(self::FORMAT);
    }
}
