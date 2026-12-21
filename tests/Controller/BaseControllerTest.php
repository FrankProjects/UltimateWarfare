<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Controller;

use FrankProjects\UltimateWarfare\Controller\BaseController;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use TypeError;
use UnexpectedValueException;

class BaseControllerTest extends TestCase
{
    public function testGameRuleMessagesAreShown(): void
    {
        $controller = new ErrorMessageController();
        $controller->setLogger(self::createStub(LoggerInterface::class));

        self::assertSame('Not enough cash', $controller->errorMessage(new RuntimeException('Not enough cash')));
        self::assertSame('Bad amount', $controller->errorMessage(new InvalidArgumentException('Bad amount')));
    }

    public function testOtherErrorsAreLoggedAndHidden(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::exactly(3))->method('error');
        $controller = new ErrorMessageController();
        $controller->setLogger($logger);

        $exceptions = [
            new TypeError('Argument #1 ($id) must be of type int, called in /var/www/src/Entity/Player.php'),
            new LogicException('internal'),
            // A subclass of RuntimeException, like the database exceptions: not a game rule
            new UnexpectedValueException('SQLSTATE[42S02]: Base table or view not found: player_secret'),
        ];
        foreach ($exceptions as $exception) {
            self::assertSame(BaseController::GENERIC_ERROR_MESSAGE, $controller->errorMessage($exception));
        }
    }
}
