<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\CatRepository;
use App\Services\CatService;
use Twig\Environment;

final class CatController
{
    public function __construct(
        private readonly CatService $cats,
        private readonly CatRepository $repository,
        private readonly Environment $twig,
    ) {
    }

    public function index(Request $request, array $params = []): Response
    {
        $error = null;

        try {
            $result = $this->cats->paginate($request->query);
        } catch (HttpException $exception) {
            $error = $exception->getMessage();
            $result = $this->cats->paginate([], 10);
        }

        $paginationQuery = [];
        foreach (['sex', 'age', 'age_min', 'age_max', 'q'] as $key) {
            if (isset($result['filters'][$key])) {
                $paginationQuery[$key] = $result['filters'][$key];
            }
        }

        $success = match ($request->query['success'] ?? null) {
            'created' => 'Кошка добавлена в реестр.',
            'updated' => 'Данные кошки обновлены.',
            'deleted' => 'Кошка удалена из реестра.',
            default => null,
        };

        return Response::html($this->twig->render('cats/index.twig', [
            'cats' => $result['items'],
            'meta' => $result['meta'],
            'filters' => $result['filters'],
            'paginationQuery' => $paginationQuery,
            'error' => $error,
            'success' => $success,
        ]));
    }

    public function create(Request $request, array $params = []): Response
    {
        return $this->renderForm($request, null, [], []);
    }

    public function store(Request $request, array $params = []): Response
    {
        $input = $this->formInput($request);

        try {
            $this->cats->create($input);
        } catch (ValidationException $exception) {
            return $this->renderForm($request, null, $input, $exception->getDetails(), 422);
        }

        return Response::redirect('/?success=created');
    }

    public function edit(Request $request, array $params): Response
    {
        $cat = $this->cats->get((int) $params['id']);

        return $this->renderForm($request, $cat, [], []);
    }

    public function update(Request $request, array $params): Response
    {
        $id = (int) $params['id'];
        $input = $this->formInput($request);

        try {
            $this->cats->update($id, $input);
        } catch (ValidationException $exception) {
            $cat = $this->cats->get($id);

            return $this->renderForm($request, $cat, $input, $exception->getDetails(), 422);
        }

        return Response::redirect('/?success=updated');
    }

    public function destroy(Request $request, array $params): Response
    {
        $this->cats->delete((int) $params['id']);

        return Response::redirect('/?success=deleted');
    }

    /**
     * @return array<string, mixed>
     */
    private function formInput(Request $request): array
    {
        $input = $request->post;

        // Чекбоксы не отправляются, если ни один не отмечен. Для формы это
        // означает «отцов нет», а не «оставить как было».
        if (!array_key_exists('father_ids', $input)) {
            $input['father_ids'] = [];
        }

        return $input;
    }

    /**
     * @param array<string, mixed>|null $cat
     * @param array<string, mixed> $form
     * @param array<string, list<string>> $errors
     */
    private function renderForm(
        Request $request,
        ?array $cat,
        array $form,
        array $errors,
        int $status = 200,
    ): Response {
        $excludeId = $cat === null ? null : (int) $cat['id'];
        $form = $this->formValues($cat, $form);

        return Response::html($this->twig->render('cats/form.twig', [
            'cat' => $cat,
            'form' => $form,
            'mothers' => $this->repository->allForSelect('female', $excludeId),
            'fathers' => $this->repository->allForSelect('male', $excludeId),
            'errors' => $errors,
            'isEdit' => $cat !== null,
            'action' => $cat === null ? '/cats' : '/cats/' . $cat['id'],
        ]), $status);
    }

    /**
     * @param array<string, mixed>|null $cat
     * @param array<string, mixed> $form
     * @return array{name: mixed, sex: mixed, age: mixed, mother_id: mixed, father_ids: list<int>}
     */
    private function formValues(?array $cat, array $form): array
    {
        $values = [
            'name' => '',
            'sex' => 'male',
            'age' => '',
            'mother_id' => '',
            'father_ids' => [],
        ];

        if ($cat !== null) {
            $values = [
                'name' => $cat['name'],
                'sex' => $cat['sex'],
                'age' => $cat['age'],
                'mother_id' => $cat['mother_id'] ?? '',
                'father_ids' => array_map('intval', $cat['father_ids'] ?? []),
            ];
        }

        $values = array_merge($values, $form);

        foreach (['name', 'sex', 'age', 'mother_id'] as $key) {
            if (is_array($values[$key])) {
                $values[$key] = '';
            }
        }

        $fatherIds = $values['father_ids'] ?? [];
        if (!is_array($fatherIds)) {
            $fatherIds = $fatherIds === '' || $fatherIds === null ? [] : [$fatherIds];
        }

        $values['father_ids'] = array_values(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $fatherIds),
            static fn (int $id): bool => $id > 0,
        ));

        return $values;
    }
}
