<?php

namespace App\Module\Main\Service;

final class DemoProfileService
{
    public const USERNAME = '__demo__';

    public function load(): array
    {
        $skills = [
            ['name' => 'Software Engineering', 'context' => 'Expert · 6 jaar ervaring', 'endorsements' => 12],
            ['name' => 'PHP', 'context' => 'Gevorderd · 5 jaar ervaring', 'endorsements' => 8],
            ['name' => 'Symfony', 'context' => 'Gevorderd · 4 jaar ervaring'],
            ['name' => 'PostgreSQL', 'context' => 'Gevorderd · 4 jaar ervaring'],
            ['name' => 'Cybersecurity', 'context' => 'Gemiddeld · 3 jaar ervaring'],
        ];

        $experience = [
            [
                'company' => 'Demo Technology',
                'duration' => '4 jaar',
                'location' => 'Hybrid',
                'logo' => null,
                'paginationKey' => 'positions_demo01',
                'total' => 2,
                'positions' => [
                    [
                        'title' => 'Lead Software Engineer',
                        'type' => 'Full-time',
                        'location' => 'Nederland',
                        'period' => '01-2025 – heden',
                        'description' => 'Verantwoordelijk voor softwarearchitectuur, technische besluitvorming en begeleiding van ontwikkelteams.',
                    ],
                    [
                        'title' => 'Software Engineer',
                        'type' => 'Full-time',
                        'location' => 'Nederland',
                        'period' => '09-2022 – 12-2024',
                        'description' => 'Ontwikkeling van schaalbare webapplicaties en backendservices.',
                    ],
                ],
            ],
            [
                'company' => 'Demo Digital Solutions',
                'logo' => null,
                'paginationKey' => 'positions_demo02',
                'total' => 1,
                'positions' => [
                    [
                        'title' => 'Junior Software Developer',
                        'type' => 'Full-time',
                        'location' => 'Nederland',
                        'period' => '02-2020 – 08-2022',
                        'description' => 'Ontwikkeling en onderhoud van webapplicaties en REST APIs.',
                    ],
                ],
            ],
        ];

        $education = [
            [
                'school' => 'Demo University',
                'skills' => 'Software Engineering, Python en PostgreSQL',
                'degree' => 'Bachelor of Science',
                'fieldOfStudy' => 'Computer Science',
                'logo' => null,
                'startDate' => new \DateTimeImmutable('2018-09-01'),
                'endDate' => new \DateTimeImmutable('2022-07-01'),
                'description' => 'Software engineering, algoritmen, databases en computerarchitectuur.',
            ],
            [
                'school' => 'Demo College',
                'skills' => 'HTML, CSS, JavaScript en PHP',
                'degree' => 'Software Development',
                'fieldOfStudy' => 'Information Technology',
                'logo' => null,
                'startDate' => new \DateTimeImmutable('2015-09-01'),
                'endDate' => new \DateTimeImmutable('2018-07-01'),
                'description' => 'Webontwikkeling en softwareontwikkeling.',
            ],
        ];

        $certificates = [
            [
                'title' => 'Software Architecture Professional',
                'issuer' => 'Demo Certification Institute',
                'logo' => null,
                'issuedOn' => new \DateTimeImmutable('2025-03-01'),
                'expiresOn' => null,
                'credential' => 'DEMO-2025-001',
                'url' => null,
            ],
            [
                'title' => 'Cybersecurity Fundamentals',
                'issuer' => 'Demo Security Academy',
                'logo' => null,
                'issuedOn' => new \DateTimeImmutable('2024-06-01'),
                'expiresOn' => null,
                'credential' => 'DEMO-2024-002',
                'url' => null,
            ],
        ];

        $received = [
            [
                'name' => 'Alex Morgan',
                'initials' => 'AM',
                'headline' => 'Engineering Manager',
                'relation' => 'Voormalig leidinggevende',
                'date' => new \DateTimeImmutable('2026-10-15'),
                'text' => 'Een betrouwbare software engineer met sterke technische en communicatieve vaardigheden.',
            ],
            [
                'name' => 'Sam de Vries',
                'initials' => 'SV',
                'headline' => 'Product Owner',
                'relation' => 'Samengewerkt aan softwareprojecten',
                'date' => new \DateTimeImmutable('2026-06-20'),
                'text' => 'Combineert technische expertise met een uitstekend begrip van productontwikkeling.',
            ],
        ];

        $given = [
            [
                'name' => 'Jamie Bakker',
                'initials' => 'JB',
                'headline' => 'DevOps Engineer',
                'relation' => 'Voormalig collega',
                'date' => new \DateTimeImmutable('2026-09-10'),
                'text' => 'Een deskundige collega met veel aandacht voor betrouwbaarheid en infrastructuur.',
            ],
        ];

        $suggestions = [
            [
                'name' => 'Alex Morgan',
                'initials' => 'AM',
                'headline' => 'Software Engineer | Backend Development',
                'action' => 'Verbinden',
                'mutual' => '8 gezamenlijke connecties',
            ],
            [
                'name' => 'Sam de Vries',
                'initials' => 'SV',
                'headline' => 'Product Owner | Open-source projecten',
                'action' => 'Volgen',
                'mutual' => '3 gezamenlijke connecties',
            ],
            [
                'name' => 'Jamie Bakker',
                'initials' => 'JB',
                'headline' => 'DevOps Engineer | Linux & Cloud',
                'action' => 'Verbinden',
                'mutual' => '5 gezamenlijke connecties',
            ],
            [
                'name' => 'Robin Jansen',
                'initials' => 'RJ',
                'headline' => 'Full-stack Developer',
                'action' => 'Verbinden',
                'mutual' => '2 gezamenlijke connecties',
            ],
            [
                'name' => 'Noa Visser',
                'initials' => 'NV',
                'headline' => 'UX/UI Designer',
                'action' => 'Verbinden',
                'mutual' => '4 gezamenlijke connecties',
            ],
            [
                'name' => 'Daniël Smit',
                'initials' => 'DS',
                'headline' => 'Software Development Student',
                'action' => 'Verbinden',
                'mutual' => '1 gezamenlijke connectie',
            ],
        ];

        $projects = [
            ['title' => 'Open-source Collaboration Platform', 'slug' => null],
            ['title' => 'Secure Identity Management', 'slug' => null],
            ['title' => 'Developer Documentation Portal', 'slug' => null],
        ];

        $socialLinks = [
            ['label' => 'Persoonlijke website', 'url' => 'https://example.com'],
            ['label' => 'Portfolio', 'url' => 'https://example.org'],
        ];

        $pagination = [];

        foreach ([
            'experience' => $experience,
            'education' => $education,
            'certificates' => $certificates,
            'skills' => $skills,
            'receivedRecommendations' => $received,
            'givenRecommendations' => $given,
            'socialLinks' => $socialLinks,
        ] as $key => $items) {
            $pagination[$key] = [
                'total' => count($items),
                'page' => 1,
                'pages' => 1,
            ];
        }

        return [
            'isDemo' => true,
            'username' => self::USERNAME,
            'name' => 'Morgan Taylor',
            'pronouns' => 'He/Him',
            'avatar' => null,
            'headline' => 'Lead Software Engineer | Software Architecture | Open-source Development',
            'location' => 'Utrecht, Nederland',
            'biography' => "Software engineer met een passie voor schaalbare applicaties, open-source software en technische productontwikkeling.\n\nIk werk graag samen met multidisciplinaire teams aan innovatieve en duurzame digitale oplossingen.",
            'canEdit' => false,
            'emailVerified' => true,
            'sections' => [
                'experience' => true,
                'education' => true,
                'certificates' => true,
                'skills' => true,
            ],
            'affiliations' => [
                ['name' => 'Demo Technology', 'logo' => null],
                ['name' => 'Demo University', 'logo' => null],
            ],
            'skills' => $skills,
            'topSkills' => array_slice($skills, 0, 3),
            'experience' => [],
            'experienceGroups' => $experience,
            'education' => $education,
            'certificates' => $certificates,
            'socialLinks' => $socialLinks,
            'receivedRecommendations' => $received,
            'givenRecommendations' => $given,
            'suggestions' => $suggestions,
            'projects' => $projects,
            'publicProjectCount' => count($projects),
            'projectPage' => 1,
            'projectPages' => 1,
            'pagination' => $pagination,
        ];
    }
}
