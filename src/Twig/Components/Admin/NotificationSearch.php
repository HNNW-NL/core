<?php

namespace App\Twig\Components\Admin;

use App\Entity\Account\Notification;
use App\Form\Admin\NotificationSearchType;
use App\Module\Admin\DTO\NotificationSearchDTO;
use App\Repository\Account\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\LiveComponent\Attribute\LiveAction;

#[AsLiveComponent]
class NotificationSearch extends AbstractController
{
    use DefaultActionTrait;
    use ComponentWithFormTrait;

    #[LiveProp]
    public ?NotificationSearchDTO $formData = null;

    #[LiveProp]
    public ?string $searchedTitle = null;

    #[LiveProp]
    public ?\App\Entity\Account\Account $searchedAccount = null;

    #[LiveProp]
    public bool $hasSearched = false;

    public function __construct(private NotificationRepository $notificationRepository)
    {
    }

    protected function instantiateForm(): FormInterface
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $this->denyAccessUnlessGranted('ADMIN_VIEW_DASHBOARD');
        $this->denyAccessUnlessGranted('ADMIN_MANAGE_ACCOUNTS');

        if($this->formData == null)
        {
            $this->formData = new NotificationSearchDTO();
        }
        return $this->createForm(NotificationSearchType::class, $this->formData);
    }

    public function get(): array
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $this->denyAccessUnlessGranted('ADMIN_VIEW_DASHBOARD');
        $this->denyAccessUnlessGranted('ADMIN_MANAGE_ACCOUNTS');

        return $this->hasSearched
            ? $this->notificationRepository->findByTitleAndReceiver(
                title: $this->searchedTitle,
                account: $this->searchedAccount,
            )
            : $this->notificationRepository->findLatestChanged(10);
    }

    #[LiveAction]
    public function search(): void
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $this->denyAccessUnlessGranted('ADMIN_VIEW_DASHBOARD');
        $this->denyAccessUnlessGranted('ADMIN_MANAGE_ACCOUNTS');

        $this->submitForm();

        if (!$this->getForm()->isValid()) {
            return;
        }

        $post = $this->getForm()->getData();
        $this->searchedTitle = $post->title;
        $this->searchedAccount = $post->user;
        $this->hasSearched = true;
    }
}