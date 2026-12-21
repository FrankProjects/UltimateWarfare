<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Service\Action;

use FrankProjects\UltimateWarfare\Entity\Post;
use FrankProjects\UltimateWarfare\Entity\Topic;
use FrankProjects\UltimateWarfare\Entity\User;
use FrankProjects\UltimateWarfare\Repository\PostRepository;
use FrankProjects\UltimateWarfare\Repository\TopicRepository;
use FrankProjects\UltimateWarfare\Service\Action\PostActionService;
use FrankProjects\UltimateWarfare\Service\Action\TopicActionService;
use FrankProjects\UltimateWarfare\Util\ForumHelper;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The forum controllers check this before binding an edit form, which changes the post or topic itself
 */
class ForumEditPermissionTest extends TestCase
{
    public function testAuthorCanEditOwnPostAndTopic(): void
    {
        $author = $this->createUser(1);

        $this->createPostActionService()->ensureCanEdit($this->createPostBy($author), $author);
        $this->createTopicActionService()->ensureCanEdit($this->createTopicBy($author), $author);

        $this->expectNotToPerformAssertions();
    }

    public function testAdminCanEditPostAndTopicOfOthers(): void
    {
        $author = $this->createUser(1);
        $admin = $this->createUser(2);
        $admin->addRole('ROLE_ADMIN');

        $this->createPostActionService()->ensureCanEdit($this->createPostBy($author), $admin);
        $this->createTopicActionService()->ensureCanEdit($this->createTopicBy($author), $admin);

        $this->expectNotToPerformAssertions();
    }

    public function testOtherUserCanNotEditPost(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Not enough permissions!');

        $this->createPostActionService()->ensureCanEdit(
            $this->createPostBy($this->createUser(1)),
            $this->createUser(2)
        );
    }

    public function testOtherUserCanNotEditTopic(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Not enough permissions!');

        $this->createTopicActionService()->ensureCanEdit(
            $this->createTopicBy($this->createUser(1)),
            $this->createUser(2)
        );
    }

    public function testForumBannedAuthorCanNotEditOwnPost(): void
    {
        $author = $this->createUser(1);
        $author->setForumBanned(true);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('You are forum banned!');

        $this->createPostActionService()->ensureCanEdit($this->createPostBy($author), $author);
    }

    public function testNobodyButAdminsCanEditPostOfDeletedUser(): void
    {
        $post = new Post();
        $post->setUser(null);

        $this->expectException(RuntimeException::class);

        $this->createPostActionService()->ensureCanEdit($post, $this->createUser(1));
    }

    private function createUser(int $id): User
    {
        $user = new User();
        $user->setId($id);

        return $user;
    }

    private function createPostBy(User $user): Post
    {
        $post = new Post();
        $post->setUser($user);

        return $post;
    }

    private function createTopicBy(User $user): Topic
    {
        $topic = new Topic();
        $topic->setUser($user);

        return $topic;
    }

    private function createForumHelper(): ForumHelper
    {
        return new ForumHelper(self::createStub(PostRepository::class), self::createStub(TopicRepository::class));
    }

    private function createPostActionService(): PostActionService
    {
        return new PostActionService(self::createStub(PostRepository::class), $this->createForumHelper());
    }

    private function createTopicActionService(): TopicActionService
    {
        return new TopicActionService(
            self::createStub(TopicRepository::class),
            self::createStub(PostRepository::class),
            $this->createForumHelper()
        );
    }
}
