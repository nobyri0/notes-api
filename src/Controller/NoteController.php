<?php

namespace App\Controller;

use App\Entity\Note;
use App\Repository\NoteRepository;
use Doctrine\ORM\EntityManagerInterface;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/api/notes')]
#[OA\Tag(name: 'Notes')]
class NoteController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $em,
        private NoteRepository $noteRepository,
        private ValidatorInterface $validator,
    ) {}

    #[Route('', methods: ['GET'])]
    #[OA\Get(
        path: '/api/notes',
        summary: 'Get list of notes',
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false,
                description: 'Search by title or content',
                schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'sort', in: 'query', required: false,
                description: 'Sort field (e.g. createdAt)',
                schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'order', in: 'query', required: false,
                description: 'Sort order: asc or desc',
                schema: new OA\Schema(type: 'string', enum: ['asc', 'desc'])),
        ],
        responses: [
            new OA\Response(response: 200, description: 'List of notes',
                content: new OA\JsonContent(type: 'array',
                    items: new OA\Items(ref: new Model(type: Note::class)))),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        $search = $request->query->get('search');
        $sort   = $request->query->get('sort', 'id');
        $order  = strtoupper($request->query->get('order', 'ASC'));

        $allowedSort  = ['id', 'title', 'createdAt'];
        $allowedOrder = ['ASC', 'DESC'];

        if (!in_array($sort, $allowedSort))   $sort  = 'id';
        if (!in_array($order, $allowedOrder)) $order = 'ASC';

        $notes = $this->noteRepository->findBySearchAndSort($search, $sort, $order);

        return $this->json($this->serializeNotes($notes), Response::HTTP_OK);
    }

    #[Route('/{id}', methods: ['GET'])]
    #[OA\Get(
        path: '/api/notes/{id}',
        summary: 'Get a single note',
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true,
                schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Note found',
                content: new OA\JsonContent(ref: new Model(type: Note::class))),
            new OA\Response(response: 404, description: 'Note not found'),
        ]
    )]
    public function show(int $id): JsonResponse
    {
        $note = $this->noteRepository->find($id);
        if (!$note) {
            return $this->json(['error' => 'Note not found'], Response::HTTP_NOT_FOUND);
        }

        return $this->json($this->serializeNote($note), Response::HTTP_OK);
    }

    #[Route('', methods: ['POST'])]
    #[OA\Post(
        path: '/api/notes',
        summary: 'Create a new note',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['title'],
                properties: [
                    new OA\Property(property: 'title',   type: 'string', example: 'My note'),
                    new OA\Property(property: 'content', type: 'string', example: 'Note content'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Note created',
                content: new OA\JsonContent(ref: new Model(type: Note::class))),
            new OA\Response(response: 400, description: 'Validation error'),
        ]
    )]
    public function create(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['error' => 'Invalid JSON'], Response::HTTP_BAD_REQUEST);
        }

        $note = new Note();
        $note->setTitle($data['title'] ?? '');
        $note->setContent($data['content'] ?? null);

        $errors = $this->validator->validate($note);
        if (count($errors) > 0) {
            return $this->json($this->formatErrors($errors), Response::HTTP_BAD_REQUEST);
        }

        $this->em->persist($note);
        $this->em->flush();

        return $this->json($this->serializeNote($note), Response::HTTP_CREATED);
    }

    #[Route('/{id}', methods: ['PUT'])]
    #[OA\Put(
        path: '/api/notes/{id}',
        summary: 'Update a note',
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true,
                schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'title',   type: 'string'),
                    new OA\Property(property: 'content', type: 'string'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Note updated',
                content: new OA\JsonContent(ref: new Model(type: Note::class))),
            new OA\Response(response: 400, description: 'Validation error'),
            new OA\Response(response: 404, description: 'Note not found'),
        ]
    )]
    public function update(int $id, Request $request): JsonResponse
    {
        $note = $this->noteRepository->find($id);
        if (!$note) {
            return $this->json(['error' => 'Note not found'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['error' => 'Invalid JSON'], Response::HTTP_BAD_REQUEST);
        }

        if (isset($data['title']))   $note->setTitle($data['title']);
        if (array_key_exists('content', $data)) $note->setContent($data['content']);

        $errors = $this->validator->validate($note);
        if (count($errors) > 0) {
            return $this->json($this->formatErrors($errors), Response::HTTP_BAD_REQUEST);
        }

        $this->em->flush();

        return $this->json($this->serializeNote($note), Response::HTTP_OK);
    }

    #[Route('/{id}', methods: ['DELETE'])]
    #[OA\Delete(
        path: '/api/notes/{id}',
        summary: 'Delete a note',
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true,
                schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Note deleted'),
            new OA\Response(response: 404, description: 'Note not found'),
        ]
    )]
    public function delete(int $id): JsonResponse
    {
        $note = $this->noteRepository->find($id);
        if (!$note) {
            return $this->json(['error' => 'Note not found'], Response::HTTP_NOT_FOUND);
        }

        $this->em->remove($note);
        $this->em->flush();

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    // ─── helpers ────────────────────────────────────────────────────────────

    private function serializeNote(Note $note): array
    {
        return [
            'id'        => $note->getId(),
            'title'     => $note->getTitle(),
            'content'   => $note->getContent(),
            'createdAt' => $note->getCreatedAt()?->format(\DateTimeInterface::ATOM),
        ];
    }

    private function serializeNotes(array $notes): array
    {
        return array_map(fn(Note $n) => $this->serializeNote($n), $notes);
    }

    private function formatErrors(mixed $errors): array
    {
        $result = [];
        foreach ($errors as $error) {
            $result[] = [
                'field'   => $error->getPropertyPath(),
                'message' => $error->getMessage(),
            ];
        }
        return ['errors' => $result];
    }
}