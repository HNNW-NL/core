<?php

declare(strict_types=1);

namespace App\Module\Admin\Service;

use App\Entity\Log\AuditLog;
use App\Entity\Log\SystemLog;
use App\Form\Admin\AuditLogSearchType;
use App\Form\Admin\SystemLogSearchType;
use App\Module\Admin\DTO\AuditLogSearchDTO;
use App\Module\Admin\DTO\AuditLogSearchDisplayDTO;
use App\Module\Admin\DTO\SystemLogSearchDTO;
use App\Module\Admin\DTO\SystemLogSearchDisplayDTO;
use App\Twig\Components\Shared\Search\SearchDTO;

final class AdminLogSearchConfiguration
{
    public function audit(): SearchDTO
    {
        $configuration = new SearchDTO();
        $configuration->entity = AuditLog::class;
        $configuration->form = AuditLogSearchType::class;
        $configuration->dto = AuditLogSearchDTO::class;
        $configuration->displayDTO = AuditLogSearchDisplayDTO::class;
        $configuration->orderBy = ['id' => 'DESC'];

        return $configuration;
    }

    public function system(): SearchDTO
    {
        $configuration = new SearchDTO();
        $configuration->entity = SystemLog::class;
        $configuration->form = SystemLogSearchType::class;
        $configuration->dto = SystemLogSearchDTO::class;
        $configuration->displayDTO = SystemLogSearchDisplayDTO::class;
        $configuration->orderBy = ['id' => 'DESC'];

        return $configuration;
    }
}
