<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Request;
use App\Core\Response;
use App\Model\Note;

final class NoteController extends BaseController
{
    public function index(Request $request): void
    {
        $user = $this->requireUser($request);
        if ($user === null) {
            return;
        }
        $notes = Note::forUser((int) $user['id']);
        Response::json(['data' => array_map([$this, 'present'], $notes)]);
    }

    public function show(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        if ($user === null) {
            return;
        }
        $note = $this->findOwned($params, (int) $user['id']);
        if ($note === null) {
            $this->noteNotFound();
            return;
        }
        Response::json(['data' => $this->present($note)]);
    }

    public function store(Request $request): void
    {
        $user = $this->requireUser($request);
        if ($user === null || !$this->requireCsrf($request)) {
            return;
        }
        $input = $request->input();
        $errors = [];
        $title = $this->validateTitle($input['title'] ?? null, $errors);
        $body = $this->validateBody($input['body'] ?? '', $errors);
        if ($errors !== []) {
            $this->validationFailed($errors);
            return;
        }
        $note = Note::create((int) $user['id'], $title, $body);
        Response::json(['data' => $this->present($note)], 201, ['Location' => url('/api/notes/' . $note['id'])]);
    }

    public function update(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        if ($user === null || !$this->requireCsrf($request)) {
            return;
        }
        $note = $this->findOwned($params, (int) $user['id']);
        if ($note === null) {
            $this->noteNotFound();
            return;
        }
        $input = $request->input();
        if (!array_key_exists('title', $input) && !array_key_exists('body', $input)) {
            $this->validationFailed(['title' => 'Provide a title or body to update.']);
            return;
        }
        $errors = [];
        $title = array_key_exists('title', $input) ? $this->validateTitle($input['title'], $errors) : (string) $note['title'];
        $body = array_key_exists('body', $input) ? $this->validateBody($input['body'], $errors) : (string) $note['body'];
        if ($errors !== []) {
            $this->validationFailed($errors);
            return;
        }
        $updated = Note::update((int) $note['id'], (int) $user['id'], $title, $body);
        if ($updated === null) {
            $this->noteNotFound();
            return;
        }
        Response::json(['data' => $this->present($updated)]);
    }

    public function destroy(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        if ($user === null || !$this->requireCsrf($request)) {
            return;
        }
        $note = $this->findOwned($params, (int) $user['id']);
        if ($note === null) {
            $this->noteNotFound();
            return;
        }
        Note::delete((int) $note['id'], (int) $user['id']);
        Response::noContent();
    }

    private function findOwned(array $params, int $userId): ?array
    {
        $raw = (string) ($params['id'] ?? '');
        if ($raw === '' || !ctype_digit($raw)) {
            return null;
        }
        $id = (int) $raw;
        if ($id < 1) {
            return null;
        }
        return Note::findForUser($id, $userId);
    }

    private function noteNotFound(): void
    {
        Response::json(['error' => ['code' => 'not_found', 'message' => 'Note not found.']], 404);
    }

    private function validationFailed(array $errors): void
    {
        Response::json([
            'error' => [
                'code' => 'validation_failed',
                'message' => 'The submitted data is invalid.',
                'fields' => $errors,
            ],
        ], 422);
    }

    private function validateTitle(mixed $value, array &$errors): string
    {
        if (!is_string($value)) {
            $errors['title'] = 'Title is required.';
            return '';
        }
        $title = trim($value);
        if ($title === '') {
            $errors['title'] = 'Title is required.';
            return '';
        }
        if (str_len($title) > 120) {
            $errors['title'] = 'Title may not be longer than 120 characters.';
            return '';
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $title) === 1) {
            $errors['title'] = 'Title may not contain control characters.';
        }
        return $title;
    }

    private function validateBody(mixed $value, array &$errors): string
    {
        if ($value === null) {
            return '';
        }
        if (!is_string($value)) {
            $errors['body'] = 'Body must be a string.';
            return '';
        }
        $body = trim($value);
        if (strlen($body) > 20000) {
            $errors['body'] = 'Body may not be longer than 20000 characters.';
            return '';
        }
        return $body;
    }

    private function present(array $note): array
    {
        return [
            'id' => (int) $note['id'],
            'title' => (string) $note['title'],
            'body' => (string) $note['body'],
            'created_at' => (string) $note['created_at'],
            'updated_at' => (string) $note['updated_at'],
        ];
    }
}
