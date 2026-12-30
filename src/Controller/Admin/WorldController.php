<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Controller\Admin;

use FrankProjects\UltimateWarfare\Entity\World;
use FrankProjects\UltimateWarfare\Form\Admin\World\MapConfigurationType;
use FrankProjects\UltimateWarfare\Form\Admin\WorldType;
use FrankProjects\UltimateWarfare\Repository\WorldRepository;
use FrankProjects\UltimateWarfare\Service\Action\WorldActionService;
use FrankProjects\UltimateWarfare\Service\WorldGeneratorService;
use FrankProjects\UltimateWarfare\Controller\BaseController;
use Symfony\Component\Form\ClickableInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class WorldController extends BaseController
{
    private WorldRepository $worldRepository;
    private WorldActionService $worldActionService;
    private WorldGeneratorService $worldGeneratorService;

    public function __construct(
        WorldRepository $worldRepository,
        WorldActionService $worldActionService,
        WorldGeneratorService $worldGeneratorService
    ) {
        $this->worldRepository = $worldRepository;
        $this->worldActionService = $worldActionService;
        $this->worldGeneratorService = $worldGeneratorService;
    }

    public function create(Request $request): Response
    {
        $world = new World();
        $world->setStartTimestamp(time());
        $world->setEndTimestamp(time() + World::DEFAULT_DURATION_SECONDS);
        $form = $this->createForm(WorldType::class, $world);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->worldRepository->save($world);
            $this->addFlash('success', "You successfully created new world, now generate its map");
            return $this->redirectToRoute('Admin/World/Generate', ['worldId' => $world->getId()]);
        }

        return $this->render(
            'admin/world/create.html.twig',
            [
                'form' => $form->createView(),
            ]
        );
    }

    public function list(): Response
    {
        return $this->render(
            'admin/world/list.html.twig',
            [
                'worlds' => $this->worldRepository->findAll()
            ]
        );
    }

    public function edit(Request $request, int $worldId): Response
    {
        $world = $this->worldRepository->find($worldId);
        if ($world === null) {
            $this->addFlash('error', 'World does not exist');
            return $this->redirectToRoute('Admin/World/List');
        }

        $form = $this->createForm(WorldType::class, $world);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->worldRepository->save($world);
            $this->addFlash('success', "You successfully edited world");
            return $this->redirectToRoute('Admin/World/List');
        }

        return $this->render(
            'admin/world/edit.html.twig',
            [
                'form' => $form->createView()
            ]
        );
    }

    public function remove(Request $request, int $worldId): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('admin_world_remove_' . $worldId, (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid CSRF token');
            return $this->redirectToRoute('Admin/World/List');
        }

        try {
            $this->worldActionService->remove($worldId);
            $this->addFlash('success', 'World removed!');
        } catch (Throwable $e) {
            $this->addFlash('error', $this->getErrorMessage($e));
        }

        return $this->redirectToRoute('Admin/World/List');
    }

    public function reset(Request $request, int $worldId): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('admin_world_reset_' . $worldId, (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid CSRF token');
            return $this->redirectToRoute('Admin/World/List');
        }

        try {
            $this->worldActionService->reset($worldId);
            $this->addFlash('success', 'World reset!');
        } catch (Throwable $e) {
            $this->addFlash('error', $this->getErrorMessage($e));
        }

        return $this->redirectToRoute('Admin/World/List');
    }

    public function generate(Request $request, int $worldId): Response
    {
        set_time_limit(300);

        $world = $this->worldRepository->find($worldId);
        if ($world === null) {
            $this->addFlash('error', 'World does not exist');
            return $this->redirectToRoute('Admin/World/List');
        }

        $map = [];
        $mapConfiguration = $world->getMapConfiguration();
        $form = $this->createForm(MapConfigurationType::class, $mapConfiguration);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $saveButton = $form->get('save');
            $save = $saveButton instanceof ClickableInterface && $saveButton->isClicked();
            $map = $this->worldGeneratorService->generate($world, $save);
            if ($save) {
                $this->addFlash('success', 'Saved generated map!');
            }

            // Rebuild the form so the (possibly randomly picked) seed is shown and reused on save
            $form = $this->createForm(MapConfigurationType::class, $mapConfiguration);
        }

        return $this->render(
            'admin/world/generator.html.twig',
            [
                'map' => $map,
                'form' => $form->createView(),
            ]
        );
    }
}
