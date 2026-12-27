<?php

declare(strict_types=1);

namespace App\WorkOrder\Dto;

use App\Common\Util\Normalizer;
use App\WorkOrder\Entity\WorkObject;
use Symfony\Component\Validator\Constraints as Assert;

final class WorkObjectSaveDto
{
    #[Assert\NotNull]
    public ?int $clientId = null;
    public ?string $clientName = null;

    #[Assert\Length(max: 50)]
    public ?string $identifier = null {
        set => Normalizer::normalizeIdentifier($value);
    }

    /** @var array<string, string|null> */
    #[Assert\All([new Assert\Length(max: 255)])]
    public array $attributes = [];

    public static function fromWorkObject(WorkObject $object): self
    {
        $dto = new self();
        $dto->clientId = $object->getClient()->getId();
        $dto->clientName = $object->getClient()->getUser()->getFullName();
        $dto->identifier = $object->getIdentifier();
        $dto->attributes = $object->getAttributes();

        return $dto;
    }
}
