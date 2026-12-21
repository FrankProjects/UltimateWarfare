<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Controller;

use FrankProjects\UltimateWarfare\Exception\WorldRegionNotFoundException;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Service\Attribute\Required;
use Throwable;

class BaseController extends AbstractController
{
    /**
     * Exceptions whose message is written for the player (game rules such as "Not enough cash"). Only these exact
     * classes: subclasses, such as Doctrine's exceptions, can carry SQL or other internals.
     */
    private const array USER_FACING_EXCEPTIONS = [
        RuntimeException::class,
        InvalidArgumentException::class,
        AccessDeniedException::class,
        WorldRegionNotFoundException::class,
    ];

    public const string GENERIC_ERROR_MESSAGE = 'An error occurred, please try again later.';

    private ?LoggerInterface $logger = null;

    #[Required]
    public function setLogger(LoggerInterface $logger): void
    {
        $this->logger = $logger;
    }

    /**
     * The message of an exception to show the user: the exception's own message when it is a game rule, otherwise a
     * generic message, and the exception is logged
     */
    protected function getErrorMessage(Throwable $e): string
    {
        if (in_array($e::class, self::USER_FACING_EXCEPTIONS, true)) {
            return $e->getMessage();
        }

        $this->logger?->error('Unexpected error in ' . static::class . ': ' . $e->getMessage(), ['exception' => $e]);

        return self::GENERIC_ERROR_MESSAGE;
    }
}
