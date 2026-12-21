<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Controller;

use FrankProjects\UltimateWarfare\Controller\BaseController;
use Throwable;

/**
 * Makes the protected helper callable from the test
 */
final class ErrorMessageController extends BaseController
{
    public function errorMessage(Throwable $e): string
    {
        return $this->getErrorMessage($e);
    }
}
