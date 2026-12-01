<?php

namespace App\DataFixtures\Log;

use App\Entity\Log\SystemLog;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class SystemLogFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        for ($i = 1; $i <= 21; $i++) {
            $systemLog = new SystemLog();
            $systemLog->setCode(1);
            $systemLog->setLevel('1');
            $systemLog->setContextJson([]);

            $systemLog->setMessage(match ($i) {
                1 => 'A system message',
                2 => 'A second system log',
                default => 'system log '.$i,
            });

            if ($i === 1) {
                $systemLog->setRoute('/');
                $systemLog->setMethod('get');
                $systemLog->setRequestIp('127.0.0.1');
            }

            $manager->persist($systemLog);
        }

        $manager->flush();
    }
}
