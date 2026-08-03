<?php

namespace Cryonighter\ValidationOverrideBundle\Tests\Fixtures;

use Symfony\Component\Validator\Constraints as Assert;

class DummyDto
{
    #[Assert\NotBlank]
    #[Assert\Length(min: 3)]
    public string $name = '';

    #[Assert\NotBlank]
    #[Assert\Positive]
    public int $amount = 0;
}
