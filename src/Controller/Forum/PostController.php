<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Controller\Forum;

use FrankProjects\UltimateWarfare\Exception\ForumDisabledException;
use FrankProjects\UltimateWarfare\Form\Forum\PostType;
use FrankProjects\UltimateWarfare\Repository\PostRepository;
use FrankProjects\UltimateWarfare\Service\Action\PostActionService;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PostController extends BaseForumController
{
    private PostRepository $postRepository;
    private PostActionService $postActionService;

    public function __construct(
        PostRepository $postRepository,
        PostActionService $postActionService
    ) {
        $this->postRepository = $postRepository;
        $this->postActionService = $postActionService;
    }

    public function remove(Request $request, int $postId): RedirectResponse
    {
        try {
            $this->ensureForumEnabled();
        } catch (ForumDisabledException) {
            return $this->redirectToRoute('Forum');
        }

        $post = $this->postRepository->find($postId);

        $user = $this->getGameUser();
        if ($user === null) {
            $this->addFlash('error', 'You are not logged in!');
            return $this->redirectToRoute('Forum');
        }

        if ($post === null) {
            $this->addFlash('error', 'No such post!');
            return $this->redirectToRoute('Forum');
        }

        $topic = $post->getTopic();

        if (!$this->isCsrfTokenValid('forum_post_remove_' . $postId, (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid request, please try again.');
            return $this->redirectToRoute('Forum/Topic', ['topicId' => $topic->getId()]);
        }

        try {
            $this->postActionService->remove($post, $user);
            $this->addFlash('success', 'Post removed');
        } catch (Throwable $e) {
            $this->addFlash('error', $this->getErrorMessage($e));
        }

        return $this->redirectToRoute('Forum/Topic', ['topicId' => $topic->getId()]);
    }

    public function edit(Request $request, int $postId): Response
    {
        try {
            $this->ensureForumEnabled();
        } catch (ForumDisabledException) {
            return $this->render('forum/forum_disabled.html.twig');
        }

        $post = $this->postRepository->find($postId);

        if ($post === null) {
            $this->addFlash('error', 'No such post!');
            return $this->redirectToRoute('Forum');
        }

        $topic = $post->getTopic();
        $user = $this->getGameUser();
        if ($user === null) {
            $this->addFlash('error', 'You are not logged in!');
            return $this->redirectToRoute('Forum/Topic', ['topicId' => $topic->getId()]);
        }

        // Before the form is bound, as binding changes the post itself
        try {
            $this->postActionService->ensureCanEdit($post, $user);
        } catch (Throwable $e) {
            $this->addFlash('error', $this->getErrorMessage($e));
            return $this->redirectToRoute('Forum/Topic', ['topicId' => $topic->getId()]);
        }

        $form = $this->createForm(PostType::class, $post);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->postActionService->edit($post, $user);
                $this->addFlash('success', 'Successfully edited post');
            } catch (Throwable $e) {
                $this->addFlash('error', $this->getErrorMessage($e));
            }

            return $this->redirectToRoute('Forum/Topic', ['topicId' => $topic->getId()]);
        }

        return $this->render(
            'forum/post_edit.html.twig',
            [
                'topic' => $topic,
                'user' => $user,
                'form' => $form->createView()
            ]
        );
    }
}
