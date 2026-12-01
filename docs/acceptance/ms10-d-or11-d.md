# Testbewijs voor MS10-D en OR11-D

Bron: Technische roadmap Definitieve v1, p. 26–27 (werkitems) en p. 45–47 (pagina-acceptatie). Deze notitie kan mee in de PR-beschrijving. De onafhankelijke review, demonstratie op de testomgeving en merge naar `develop` horen bij de uiteindelijke aftekening.

## Uitvoeren

Gebruik de aparte PostgreSQL-testdatabase uit de README met de bestaande migraties en geïnstalleerde frontendafhankelijkheden. De tests maken eigen fictieve accounts (D1 en D2 als deelnemers, L1 als projectleider, O1 als organisatiebeheerder), organisaties, projecten, werkpakketten en taken aan. De bestaande DAMA-extensie draait de gegevens per test terug.

```sh
php vendor/bin/phpunit --do-not-fail-on-deprecation tests/Module/Main/Controller/Ms10AcceptanceTest.php tests/Module/Org/Controller/Or11AcceptanceTest.php
```

De optionele PHPUnit-vlag laat de al bekende Doctrine-waarschuwing over de statusmapping zien zonder die als functiefout te tellen.

## Resultaat op 1 december 2026

| Geteste codebasis | Resultaat |
| --- | --- |
| `team-3/sprint-3` op `1adb667f` | 15 scenario's uitgevoerd, alle 15 geblokkeerd door HTTP 500. In het applicatielog staat PostgreSQL `22P02`: een base32-ULID wordt als UUID-queryparameter aangeboden. |
| `develop` op `1a003d69` | 15 scenario's uitgevoerd. Dezelfde HTTP 500 treedt op, ook met de nieuwe OR11-formulieren aanwezig. |
| `team-3/sprint-2` op `54dd840c` | Dezelfde 15 scenario's slagen met 160 assertions en één bestaande Doctrine-waarschuwing. |

Sprint 2 zit nog niet in Sprint 3 of volledig in het actuele `develop`. De vergelijking van de twee bronbranches geeft conflicten in `OrganisationProjectsController`, `CreateWorkPackageHandler`, `ModifyTasksHandler` en de OR11-template. Na die integratie moet dezelfde testset draaien op de uiteindelijke PR-commit. De Sprint 2-run kan die verificatie niet vervangen.

Aanvullende regressiecontrole op Sprint 2: 52 bestaande tests uitgevoerd, waarvan 10 falen. Alle 10 zitten in `TaskEnrollmentTest`: de test verwacht een redirect naar `/work-packages`, terwijl de bijgewerkte controller naar `/tasks` terugstuurt. Stem de verwachte bestemming af tijdens de integratie en valideer de vervolgpagina en de opgeslagen taak opnieuw.

## MS10-D · `/projects/{slug}/tasks`

| Criteria | Test of reviewstap | Grens van het bewijs |
| --- | --- | --- |
| P1 | Open een project met twee werkpakketten, eigen en andermans taken, een gearchiveerde taak en een taak uit een tweede project. Vergelijk de lijst en taakgegevens. Filter op werkpakket, status en eigen taken, apart en gecombineerd. Controleer ook een leeg project, een leeg werkpakket en een lege filtercombinatie. | De getoonde DoD komt op Sprint 2 uit `description`. Afzonderlijke opslag en weergave blijven open onder B01. |
| P2, P5, T3, A1 | D1 claimt via het formulier. Na herladen is zijn profiel de opgeslagen uitvoerder. | Nog te verifiëren zodra de workflow beschikbaar is: D1 start de eigen taak, levert tekst of een link in, en OR09 toont na herladen hetzelfde resultaat, dezelfde status en dezelfde uitvoerder. Laat L1 het resultaat goedkeuren. |
| P3, T1 | Onbekend project geeft 404. Buitenstaander en oud-deelnemer krijgen 403. Een geldig claimformulier voor de verkeerde projectslug en een ongeldige CSRF-token laten de opgeslagen taak intact. Een eerder geopend formulier kan een inmiddels afgeronde taak niet claimen. | Starten, inleveren en de bijbehorende statusovergangen vallen onder de ontbrekende workflow. |
| P4, P6, T2, T4, A2 | D1 en D2 openen in aparte sessies elk het claimformulier. D1 claimt, D2 verzendt het al geopende formulier en krijgt een melding. Bij herladen staat alleen D1 opgeslagen. | Dit test twee opeenvolgende aanvragen vanuit een overlappende gebruikerssituatie. Voor gelijktijdigheid moeten de twee POST-verzoeken zelf overlappen. Na terugsturen of heropenen moet het vorige resultaat bewaard zijn, zodra resultaatbeheer beschikbaar is. |
| P7, T5, A3 | Gebruik het start- en inleverformulier van een taak die aan D1 is toegewezen. Herhaal de aanvragen als buitenstaander en als D2. Lever als D1 ook een lege of alleen uit spaties bestaande resultaattekst zonder link aan. | Open tot start/inleveren beschikbaar is. Verwacht telkens afwijzing en dezelfde taakstatus, uitvoerder en resultaatgeschiedenis bij herladen. |

Voor A2 in de testomgeving: open dezelfde vrije taak in twee afzonderlijke browsersessies. Laat beide deelnemers het formulier vrijwel tegelijk indienen en controleer in de netwerktraces dat de verzoeken overlappen. Leg de succesmelding, de melding voor de andere deelnemer en de ene opgeslagen uitvoerder vast.

## OR11-D · `/org/projects/modify/{id}/work-packages`

| Criteria | Test of reviewstap | Grens van het bewijs |
| --- | --- | --- |
| P1, P5, T3, A1 | O1 ziet het lege project met totalen op nul. Maak een werkpakket met titel, omschrijving en deadline. Controleer het pakket in MS12 en de link naar OR09. Maak een taak aan via het werkpakketformulier. Het taaktotaal stijgt van nul naar één en MS12 toont dezelfde taak met 0/1 voortgang. Wijzig daarna in een aparte test titel, omschrijving en deadline en lees de opgeslagen waarden terug. | Het huidige werkpakketmodel heeft één deadline. De PO heeft aangegeven dat een verantwoordelijke op taakniveau staat. Laat het OR11-criterium hierover expliciet bevestigen in de review. |
| P2, P6, T4, A2 | Probeer een werkpakket met een afgeronde of gearchiveerde taak te verwijderen. Controleer de foutmelding en vergelijk alle pakket- en taakrijen vóór en na het verzoek. | De bestaande Sprint 2-test controleert ook dat een leeg pakket wél kan worden verwijderd. Controle op een afzonderlijke resultaat- of historieregel vereist de resultaatopslag. |
| P3, P4, T1, T2 | Een beheerder van beide projecten gebruikt het formulier van project A voor een werkpakket uit project B. Controleer de foutmelding en dat de opgeslagen gegevens van beide projecten ongewijzigd zijn. Een toegestane wijziging behoudt de oorspronkelijke projectbinding. | Voor voortgang is 0/1 onderdeel van de nieuwe test. Gebruik daarnaast de bestaande MS12-regressietest voor afgeronde taken. |
| P7, T5, A3 | Dien een onmogelijke deadline in. Controleer de fout en een identieke database-inhoud. Test een onbekend project en laat een deelnemer zonder beheerrecht lezen en opslaan. | Voor de verantwoordelijke geldt het PO-besluit over taakniveau. Neem die afwijking op bij de definitieve OR11-aftekening. |

Leg na integratie minimaal de lege toestanden, de waarschuwing bij een conflicterende claim en de OR11-totalen vóór en na het aanmaken van de taak vast in de PR. Gebruik één testomgeving met de geïntegreerde versie en noteer de geteste commit bij de screenshots.
