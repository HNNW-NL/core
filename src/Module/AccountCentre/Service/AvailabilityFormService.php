<?php

declare(strict_types=1);

namespace App\Module\AccountCentre\Service;

use App\Entity\Account\Availability;
use App\Entity\Account\Profile;
use App\Enum\AvailabilityType;
use App\Enum\DayOfWeek;
use App\Module\AccountCentre\DTO\AvailabilityDTO;
use App\Module\AccountCentre\DTO\DayAvailabilityDTO;
use Doctrine\ORM\EntityManagerInterface;

final readonly class AvailabilityFormService
{
    private const DAYS = [
        DayOfWeek::MONDAY,
        DayOfWeek::TUESDAY,
        DayOfWeek::WEDNESDAY,
        DayOfWeek::THURSDAY,
        DayOfWeek::FRIDAY,
        DayOfWeek::SATURDAY,
        DayOfWeek::SUNDAY,
    ];

    public function __construct(
        private EntityManagerInterface $em,
    ) {}

    public function save(
        Profile $profile,
        AvailabilityDTO $dto,
    ): ?string {
        if (
            $dto->startDate === null
            || ($dto->endDate !== null && $dto->endDate < $dto->startDate)
        ) {
            return 'Ongeldige periode.';
        }

        $entries = [];

        foreach (self::DAYS as $index => $day) {
            $data = $dto->daysConfig[$index] ?? null;

            if (!$data instanceof DayAvailabilityDTO || !$data->enabled) {
                continue;
            }

            $start = $data->start ?? '';
            $end = $data->end ?? '';

            $pattern = '/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/D';

            if (
                !preg_match($pattern, $start)
                || !preg_match($pattern, $end)
            ) {
                return 'Ongeldige begin- of eindtijd.';
            }

            $startTime = new \DateTimeImmutable($start);
            $endTime = new \DateTimeImmutable($end);

            if ($startTime >= $endTime) {
                return 'De eindtijd moet na de begintijd liggen.';
            }

            $entries[] = (new Availability())
                ->setProfile($profile)
                ->setAvailabilityType(AvailabilityType::AVAILABLE)
                ->setDayOfWeek($day)
                ->setValidFrom($dto->startDate)
                ->setValidUntil($dto->endDate)
                ->setStartTime($startTime)
                ->setEndTime($endTime);
        }

        if ($entries === []) {
            return 'Selecteer minstens één dag.';
        }

        foreach ($entries as $entry) {
            $this->em->persist($entry);
        }

        $this->em->flush();

        return null;
    }
}
