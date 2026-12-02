<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Request;
use Tests\Support\ApiTestCase;

final class CatApiTest extends ApiTestCase
{
    public function testCreateCatWithMotherAndMultipleFathers(): void
    {
        $mother = $this->createCat(['name' => 'Мурка', 'sex' => 'female', 'age' => 8]);
        $father1 = $this->createCat(['name' => 'Барсик', 'sex' => 'male', 'age' => 7]);
        $father2 = $this->createCat(['name' => 'Рыжик', 'sex' => 'male', 'age' => 6]);

        $response = $this->request('POST', '/api/cats', [
            'name' => 'Котёнок',
            'sex' => 'female',
            'age' => 1,
            'mother_id' => $mother['id'],
            'father_ids' => [$father1['id'], $father2['id']],
        ]);
        $body = json_decode($response->body, true);

        self::assertSame(201, $response->status);
        self::assertSame('/api/cats/' . $body['data']['id'], $response->headers['Location']);
        self::assertSame('Котёнок', $body['data']['name']);
        self::assertSame($mother['id'], $body['data']['mother']['id']);
        self::assertSame('Мурка', $body['data']['mother']['name']);
        self::assertEqualsCanonicalizing(
            [$father1['id'], $father2['id']],
            $body['data']['father_ids'],
        );
        self::assertEqualsCanonicalizing(
            ['Барсик', 'Рыжик'],
            array_column($body['data']['fathers'], 'name'),
        );
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', $body['data']['created_at']);
    }

    public function testFatherInputValidation(): void
    {
        $father = $this->createCat(['name' => 'Барсик', 'sex' => 'male', 'age' => 7]);

        $duplicates = $this->assertError($this->request('POST', '/api/cats', [
            'name' => 'Котёнок',
            'sex' => 'female',
            'age' => 1,
            'father_ids' => [$father['id'], $father['id']],
        ]), 422, 'validation_error');
        self::assertArrayHasKey('father_ids', $duplicates['error']['details']);
        self::assertContains('Отцы не должны повторяться.', $duplicates['error']['details']['father_ids']);

        $notList = $this->assertError($this->request('POST', '/api/cats', [
            'name' => 'Котёнок',
            'sex' => 'female',
            'age' => 1,
            'father_ids' => ['one' => $father['id']],
        ]), 422, 'validation_error');
        self::assertArrayHasKey('father_ids', $notList['error']['details']);

        $emptyObject = $this->assertError($this->request('POST', '/api/cats', [
            'name' => 'Котёнок',
            'sex' => 'female',
            'age' => 1,
            'father_ids' => (object) [],
        ]), 422, 'validation_error');
        self::assertArrayHasKey('father_ids', $emptyObject['error']['details']);

        $emptyString = $this->assertError($this->request('POST', '/api/cats', [
            'name' => 'Котёнок',
            'sex' => 'female',
            'age' => 1,
            'father_ids' => '',
        ]), 422, 'validation_error');
        self::assertArrayHasKey('father_ids', $emptyString['error']['details']);
    }

    public function testListSupportsPagination(): void
    {
        $this->createCat(['name' => 'A', 'age' => 1]);
        $this->createCat(['name' => 'B', 'age' => 2]);
        $this->createCat(['name' => 'C', 'age' => 3]);
        $this->createCat(['name' => 'D', 'age' => 4]);
        $this->createCat(['name' => 'E', 'age' => 5]);

        $body = $this->json('GET', '/api/cats', null, ['page' => 1, 'per_page' => 2]);

        self::assertCount(2, $body['data']);
        self::assertSame(5, $body['meta']['total']);
        self::assertSame(3, $body['meta']['total_pages']);
        self::assertSame(1, $body['meta']['page']);
        self::assertSame(2, $body['meta']['per_page']);
        self::assertNull($body['links']['prev']);
        self::assertNotNull($body['links']['next']);

        $page3 = $this->json('GET', '/api/cats', null, ['page' => 3, 'per_page' => 2]);
        self::assertCount(1, $page3['data']);
        self::assertNotNull($page3['links']['prev']);
        self::assertNull($page3['links']['next']);

        $empty = $this->json('GET', '/api/cats', null, ['page' => 99, 'per_page' => 2]);
        self::assertSame([], $empty['data']);
        self::assertSame(5, $empty['meta']['total']);
    }

    public function testListFiltersBySexAndAge(): void
    {
        $this->createCat(['name' => 'M1', 'sex' => 'male', 'age' => 1]);
        $this->createCat(['name' => 'F1', 'sex' => 'female', 'age' => 2]);
        $this->createCat(['name' => 'M2', 'sex' => 'male', 'age' => 3]);
        $this->createCat(['name' => 'F2', 'sex' => 'female', 'age' => 4]);
        $this->createCat(['name' => 'M3', 'sex' => 'male', 'age' => 5]);

        $females = $this->json('GET', '/api/cats', null, ['sex' => 'female']);
        self::assertSame(2, $females['meta']['total']);
        self::assertSame(['F2', 'F1'], array_column($females['data'], 'name'));

        $exact = $this->json('GET', '/api/cats', null, ['age' => 3]);
        self::assertSame(1, $exact['meta']['total']);
        self::assertSame('M2', $exact['data'][0]['name']);

        $range = $this->json('GET', '/api/cats', null, ['age_min' => 2, 'age_max' => 4]);
        self::assertSame(3, $range['meta']['total']);

        $search = $this->json('GET', '/api/cats', null, ['q' => 'F']);
        self::assertSame(2, $search['meta']['total']);
    }

    public function testEmptyListHasZeroPagesAndValidLinks(): void
    {
        $body = $this->json('GET', '/api/cats');

        self::assertSame([], $body['data']);
        self::assertSame(0, $body['meta']['total']);
        self::assertSame(0, $body['meta']['total_pages']);
        self::assertNull($body['links']['next']);
        self::assertNull($body['links']['prev']);
    }

    public function testInvalidQueryIsRejectedWithUnifiedError(): void
    {
        foreach ([
            ['page' => 0],
            ['page' => 'abc'],
            ['per_page' => 101],
            ['sex' => 'unknown'],
            ['age' => 31],
            ['age' => -1],
            ['age_min' => 5, 'age_max' => 2],
        ] as $query) {
            $response = $this->request('GET', '/api/cats', null, $query);
            $body = $this->assertError($response, 400, 'invalid_query');
            self::assertArrayHasKey('details', $body['error']);
        }
    }

    public function testShowCat(): void
    {
        $cat = $this->createCat(['name' => 'Пушок']);

        $response = $this->request('GET', '/api/cats/' . $cat['id']);
        $body = json_decode($response->body, true);

        self::assertSame(200, $response->status);
        self::assertSame('Пушок', $body['data']['name']);
        self::assertNull($body['data']['mother']);
        self::assertSame([], $body['data']['father_ids']);
        self::assertSame([], $body['data']['fathers']);
    }

    public function testShowMissingCatReturns404(): void
    {
        $this->assertError($this->request('GET', '/api/cats/99999'), 404, 'not_found');
    }

    public function testPatchKeepsUnspecifiedFields(): void
    {
        $cat = $this->createCat(['name' => 'Старое имя', 'sex' => 'female', 'age' => 6]);

        $response = $this->request('PATCH', '/api/cats/' . $cat['id'], ['name' => 'Новое имя']);
        $body = json_decode($response->body, true);

        self::assertSame(200, $response->status);
        self::assertSame('Новое имя', $body['data']['name']);
        self::assertSame('female', $body['data']['sex']);
        self::assertSame(6, $body['data']['age']);
    }

    public function testPutUpdatesCat(): void
    {
        $cat = $this->createCat(['name' => 'До', 'age' => 4]);

        $response = $this->request('PUT', '/api/cats/' . $cat['id'], [
            'name' => 'После',
            'sex' => 'female',
            'age' => 5,
        ]);
        $body = json_decode($response->body, true);

        self::assertSame(200, $response->status);
        self::assertSame('После', $body['data']['name']);
        self::assertSame('female', $body['data']['sex']);
        self::assertSame(5, $body['data']['age']);
    }

    public function testParentsCanBeChangedAndCleared(): void
    {
        $mother = $this->createCat(['name' => 'Мама', 'sex' => 'female', 'age' => 9]);
        $father1 = $this->createCat(['name' => 'Папа', 'sex' => 'male', 'age' => 8]);
        $father2 = $this->createCat(['name' => 'Второй папа', 'sex' => 'male', 'age' => 7]);
        $child = $this->createCat(['name' => 'Ребёнок', 'sex' => 'female', 'age' => 2]);

        $updated = $this->json('PATCH', '/api/cats/' . $child['id'], [
            'mother_id' => $mother['id'],
            'father_ids' => [$father1['id'], $father2['id']],
        ]);

        self::assertSame($mother['id'], $updated['data']['mother_id']);
        self::assertEqualsCanonicalizing(
            [$father1['id'], $father2['id']],
            $updated['data']['father_ids'],
        );

        $changed = $this->json('PATCH', '/api/cats/' . $child['id'], [
            'father_ids' => [$father2['id']],
        ]);
        self::assertSame([$father2['id']], $changed['data']['father_ids']);

        $cleared = $this->json('PATCH', '/api/cats/' . $child['id'], [
            'mother_id' => null,
            'father_ids' => null,
        ]);

        self::assertNull($cleared['data']['mother_id']);
        self::assertNull($cleared['data']['mother']);
        self::assertSame([], $cleared['data']['father_ids']);
        self::assertSame([], $cleared['data']['fathers']);
    }

    public function testDeleteCat(): void
    {
        $cat = $this->createCat();

        $response = $this->request('DELETE', '/api/cats/' . $cat['id']);

        self::assertSame(204, $response->status);
        self::assertSame('', $response->body);
        $this->assertError($this->request('GET', '/api/cats/' . $cat['id']), 404, 'not_found');
        $this->assertError($this->request('DELETE', '/api/cats/' . $cat['id']), 404, 'not_found');
    }

    public function testInvalidJsonReturns400(): void
    {
        $response = $this->app->handle(new Request(
            'POST',
            '/api/cats',
            [],
            [],
            ['ACCEPT' => 'application/json'],
            '{"name":',
        ));

        $this->assertError($response, 400, 'invalid_json');
    }

    public function testNonObjectJsonReturns400(): void
    {
        $response = $this->app->handle(new Request(
            'POST',
            '/api/cats',
            [],
            [],
            ['ACCEPT' => 'application/json'],
            '"just a string"',
        ));

        $this->assertError($response, 400, 'invalid_json');
    }

    public function testJsonArrayReturns400(): void
    {
        foreach (['[]', '[{"name":"Кошка"}]'] as $rawBody) {
            $response = $this->app->handle(new Request(
                'POST',
                '/api/cats',
                [],
                [],
                ['ACCEPT' => 'application/json'],
                $rawBody,
            ));

            $this->assertError($response, 400, 'invalid_json');
        }
    }

    public function testEmptyJsonObjectIsNotInvalidJson(): void
    {
        $response = $this->app->handle(new Request(
            'POST',
            '/api/cats',
            [],
            [],
            ['ACCEPT' => 'application/json'],
            '{}',
        ));

        $this->assertError($response, 422, 'validation_error');
    }

    public function testMethodNotAllowedAndUnknownRoute(): void
    {
        $cat = $this->createCat();
        $response = $this->request('POST', '/api/cats/' . $cat['id']);

        $body = $this->assertError($response, 405, 'method_not_allowed');
        self::assertArrayHasKey('Allow', $response->headers);
        self::assertStringContainsString('GET', $response->headers['Allow']);
        self::assertArrayHasKey('message', $body['error']);

        $this->assertError($this->request('GET', '/api/unknown'), 404, 'not_found');
    }

    public function testRequiredFieldsAreValidated(): void
    {
        $response = $this->app->handle(new Request(
            'POST',
            '/api/cats',
            [],
            [],
            ['ACCEPT' => 'application/json'],
            '{}',
        ));
        $body = $this->assertError($response, 422, 'validation_error');

        self::assertArrayHasKey('name', $body['error']['details']);
        self::assertArrayHasKey('sex', $body['error']['details']);
        self::assertArrayHasKey('age', $body['error']['details']);
    }

    public function testFieldTypesAndRangesAreValidated(): void
    {
        $response = $this->request('POST', '/api/cats', [
            'name' => 123,
            'sex' => 'other',
            'age' => 31,
            'mother_id' => 'abc',
            'father_ids' => ['abc'],
        ]);
        $body = $this->assertError($response, 422, 'validation_error');

        self::assertArrayHasKey('name', $body['error']['details']);
        self::assertArrayHasKey('sex', $body['error']['details']);
        self::assertArrayHasKey('age', $body['error']['details']);
        self::assertArrayHasKey('mother_id', $body['error']['details']);
        self::assertArrayHasKey('father_ids', $body['error']['details']);
    }

    public function testAgeBoundariesAreAccepted(): void
    {
        $zero = $this->createCat(['name' => 'Ноль', 'age' => 0]);
        $thirty = $this->createCat(['name' => 'Тридцать', 'age' => 30]);

        self::assertSame(0, $zero['age']);
        self::assertSame(30, $thirty['age']);
    }

    public function testNameIsTrimmedAndCannotBeBlank(): void
    {
        $cat = $this->createCat(['name' => '  Барсик  ']);
        self::assertSame('Барсик', $cat['name']);

        $this->assertError(
            $this->request('POST', '/api/cats', ['name' => '   ', 'sex' => 'male', 'age' => 1]),
            422,
            'validation_error',
        );
    }

    public function testParentMustExist(): void
    {
        $body = $this->assertError($this->request('POST', '/api/cats', [
            'name' => 'Малыш',
            'sex' => 'male',
            'age' => 1,
            'mother_id' => 99999,
            'father_ids' => [99998],
        ]), 422, 'validation_error');

        self::assertArrayHasKey('mother_id', $body['error']['details']);
        self::assertArrayHasKey('father_ids', $body['error']['details']);
    }

    public function testMotherMustBeFemale(): void
    {
        $male = $this->createCat(['sex' => 'male', 'age' => 10]);

        $body = $this->assertError($this->request('POST', '/api/cats', [
            'name' => 'Малыш',
            'sex' => 'male',
            'age' => 1,
            'mother_id' => $male['id'],
        ]), 422, 'validation_error');

        self::assertArrayHasKey('mother_id', $body['error']['details']);
    }

    public function testFatherMustBeMale(): void
    {
        $female = $this->createCat(['sex' => 'female', 'age' => 10]);

        $body = $this->assertError($this->request('POST', '/api/cats', [
            'name' => 'Малыш',
            'sex' => 'male',
            'age' => 1,
            'father_ids' => [$female['id']],
        ]), 422, 'validation_error');

        self::assertArrayHasKey('father_ids', $body['error']['details']);
    }

    public function testParentMustBeOlderThanChild(): void
    {
        $mother = $this->createCat(['sex' => 'female', 'age' => 3]);
        $father = $this->createCat(['sex' => 'male', 'age' => 3]);

        $body = $this->assertError($this->request('POST', '/api/cats', [
            'name' => 'Малыш',
            'sex' => 'male',
            'age' => 3,
            'mother_id' => $mother['id'],
            'father_ids' => [$father['id']],
        ]), 422, 'validation_error');

        self::assertArrayHasKey('mother_id', $body['error']['details']);
        self::assertArrayHasKey('father_ids', $body['error']['details']);
    }

    public function testMotherCannotBeFather(): void
    {
        $mother = $this->createCat(['sex' => 'female', 'age' => 10]);

        $body = $this->assertError($this->request('POST', '/api/cats', [
            'name' => 'Малыш',
            'sex' => 'male',
            'age' => 1,
            'mother_id' => $mother['id'],
            'father_ids' => [$mother['id']],
        ]), 422, 'validation_error');

        self::assertArrayHasKey('father_ids', $body['error']['details']);
    }

    public function testSelfReferenceIsForbidden(): void
    {
        $cat = $this->createCat(['sex' => 'male', 'age' => 5]);

        $motherBody = $this->assertError($this->request('PATCH', '/api/cats/' . $cat['id'], [
            'mother_id' => $cat['id'],
        ]), 422, 'validation_error');
        self::assertArrayHasKey('mother_id', $motherBody['error']['details']);

        $fatherBody = $this->assertError($this->request('PATCH', '/api/cats/' . $cat['id'], [
            'father_ids' => [$cat['id']],
        ]), 422, 'validation_error');
        self::assertArrayHasKey('father_ids', $fatherBody['error']['details']);
    }

    public function testParentAgeCannotBeLoweredBelowChildAge(): void
    {
        $mother = $this->createCat(['name' => 'Мама', 'sex' => 'female', 'age' => 5]);
        $this->createCat(['name' => 'Ребёнок', 'age' => 2, 'mother_id' => $mother['id']]);

        $body = $this->assertError($this->request('PATCH', '/api/cats/' . $mother['id'], [
            'age' => 2,
        ]), 422, 'validation_error');

        self::assertArrayHasKey('age', $body['error']['details']);
    }

    public function testParentSexCannotBeChangedWhileItHasChildren(): void
    {
        $mother = $this->createCat(['sex' => 'female', 'age' => 5]);
        $father = $this->createCat(['sex' => 'male', 'age' => 5]);
        $this->createCat([
            'name' => 'Ребёнок',
            'sex' => 'male',
            'age' => 1,
            'mother_id' => $mother['id'],
            'father_ids' => [$father['id']],
        ]);

        $motherBody = $this->assertError($this->request('PATCH', '/api/cats/' . $mother['id'], [
            'sex' => 'male',
        ]), 422, 'validation_error');
        self::assertArrayHasKey('sex', $motherBody['error']['details']);

        $fatherBody = $this->assertError($this->request('PATCH', '/api/cats/' . $father['id'], [
            'sex' => 'female',
        ]), 422, 'validation_error');
        self::assertArrayHasKey('sex', $fatherBody['error']['details']);
    }

    public function testDeletingParentsKeepsChildAndRemovesRelations(): void
    {
        $mother = $this->createCat(['name' => 'Мама', 'sex' => 'female', 'age' => 8]);
        $father1 = $this->createCat(['name' => 'Папа', 'sex' => 'male', 'age' => 7]);
        $father2 = $this->createCat(['name' => 'Второй папа', 'sex' => 'male', 'age' => 6]);
        $child = $this->createCat([
            'name' => 'Ребёнок',
            'age' => 1,
            'mother_id' => $mother['id'],
            'father_ids' => [$father1['id'], $father2['id']],
        ]);

        self::assertSame(204, $this->request('DELETE', '/api/cats/' . $mother['id'])->status);
        self::assertSame(204, $this->request('DELETE', '/api/cats/' . $father1['id'])->status);

        $afterOneFather = $this->json('GET', '/api/cats/' . $child['id']);
        self::assertNull($afterOneFather['data']['mother_id']);
        self::assertSame([$father2['id']], $afterOneFather['data']['father_ids']);

        self::assertSame(204, $this->request('DELETE', '/api/cats/' . $father2['id'])->status);

        $body = $this->json('GET', '/api/cats/' . $child['id']);
        self::assertNull($body['data']['mother_id']);
        self::assertNull($body['data']['mother']);
        self::assertSame([], $body['data']['father_ids']);
        self::assertSame([], $body['data']['fathers']);
    }

    public function testUpdateMissingCatReturns404(): void
    {
        $this->assertError(
            $this->request('PATCH', '/api/cats/99999', ['name' => 'Нет такой']),
            404,
            'not_found',
        );
    }

    public function testPatchEmptyJsonArrayReturns400(): void
    {
        $cat = $this->createCat();

        $response = $this->app->handle(new Request(
            'PATCH',
            '/api/cats/' . $cat['id'],
            [],
            [],
            ['ACCEPT' => 'application/json'],
            '[]',
        ));

        $this->assertError($response, 400, 'invalid_json');
    }

    public function testFatherIdsObjectDoesNotClearExistingFathers(): void
    {
        $father = $this->createCat(['name' => 'Папа', 'sex' => 'male', 'age' => 7]);
        $child = $this->createCat([
            'name' => 'Ребёнок',
            'sex' => 'male',
            'age' => 1,
            'father_ids' => [$father['id']],
        ]);

        $error = $this->assertError($this->request('PATCH', '/api/cats/' . $child['id'], [
            'father_ids' => (object) [],
        ]), 422, 'validation_error');
        self::assertArrayHasKey('father_ids', $error['error']['details']);

        $after = $this->json('GET', '/api/cats/' . $child['id']);
        self::assertSame([$father['id']], $after['data']['father_ids']);
    }

    public function testPatchOnlyNameKeepsParents(): void
    {
        $mother = $this->createCat(['name' => 'Мама', 'sex' => 'female', 'age' => 9]);
        $father = $this->createCat(['name' => 'Папа', 'sex' => 'male', 'age' => 8]);
        $child = $this->createCat([
            'name' => 'Ребёнок',
            'sex' => 'male',
            'age' => 2,
            'mother_id' => $mother['id'],
            'father_ids' => [$father['id']],
        ]);

        $updated = $this->json('PATCH', '/api/cats/' . $child['id'], ['name' => 'Новое имя']);

        self::assertSame('Новое имя', $updated['data']['name']);
        self::assertSame($mother['id'], $updated['data']['mother_id']);
        self::assertSame([$father['id']], $updated['data']['father_ids']);
    }

    public function testChildAgeCannotReachParentAge(): void
    {
        $mother = $this->createCat(['name' => 'Мама', 'sex' => 'female', 'age' => 5]);
        $father = $this->createCat(['name' => 'Папа', 'sex' => 'male', 'age' => 4]);
        $child = $this->createCat([
            'name' => 'Ребёнок',
            'sex' => 'male',
            'age' => 1,
            'mother_id' => $mother['id'],
            'father_ids' => [$father['id']],
        ]);

        $error = $this->assertError($this->request('PATCH', '/api/cats/' . $child['id'], [
            'age' => 4,
        ]), 422, 'validation_error');
        self::assertArrayHasKey('father_ids', $error['error']['details']);

        $updated = $this->json('PATCH', '/api/cats/' . $child['id'], ['age' => 3]);
        self::assertSame(3, $updated['data']['age']);
    }

    public function testFatherAgeCannotBeLoweredBelowChildAge(): void
    {
        $father = $this->createCat(['name' => 'Папа', 'sex' => 'male', 'age' => 5]);
        $this->createCat([
            'name' => 'Ребёнок',
            'sex' => 'male',
            'age' => 2,
            'father_ids' => [$father['id']],
        ]);

        $error = $this->assertError($this->request('PATCH', '/api/cats/' . $father['id'], [
            'age' => 2,
        ]), 422, 'validation_error');
        self::assertArrayHasKey('age', $error['error']['details']);

        $updated = $this->json('PATCH', '/api/cats/' . $father['id'], ['age' => 3]);
        self::assertSame(3, $updated['data']['age']);
    }

    public function testSearchTreatsLikeWildcardsLiterally(): void
    {
        $this->createCat(['name' => 'Сто процентов%', 'age' => 2]);
        $this->createCat(['name' => 'a_b', 'age' => 3]);
        $this->createCat(['name' => 'axb', 'age' => 4]);
        $this->createCat(['name' => 'back\\slash', 'age' => 5]);

        $percent = $this->json('GET', '/api/cats', null, ['q' => '%']);
        self::assertSame(1, $percent['meta']['total']);
        self::assertSame('Сто процентов%', $percent['data'][0]['name']);

        $underscore = $this->json('GET', '/api/cats', null, ['q' => '_']);
        self::assertSame(1, $underscore['meta']['total']);
        self::assertSame('a_b', $underscore['data'][0]['name']);

        $backslash = $this->json('GET', '/api/cats', null, ['q' => '\\']);
        self::assertSame(1, $backslash['meta']['total']);
        self::assertSame('back\\slash', $backslash['data'][0]['name']);
    }

    public function testNameAndSearchLengthBoundaries(): void
    {
        $this->createCat(['name' => str_repeat('я', 100)]);

        $this->assertError($this->request('POST', '/api/cats', [
            'name' => str_repeat('я', 101),
            'sex' => 'male',
            'age' => 1,
        ]), 422, 'validation_error');

        $ok = $this->json('GET', '/api/cats', null, ['q' => str_repeat('я', 100)]);
        self::assertSame(1, $ok['meta']['total']);

        $this->assertError(
            $this->request('GET', '/api/cats', null, ['q' => str_repeat('я', 101)]),
            400,
            'invalid_query',
        );
    }

    public function testPaginationBoundaries(): void
    {
        foreach ([1, 100] as $perPage) {
            $body = $this->json('GET', '/api/cats', null, ['per_page' => $perPage]);
            self::assertSame($perPage, $body['meta']['per_page']);
        }

        foreach ([0, 101] as $perPage) {
            $this->assertError(
                $this->request('GET', '/api/cats', null, ['per_page' => $perPage]),
                400,
                'invalid_query',
            );
        }

        $lastPage = $this->json('GET', '/api/cats', null, ['page' => 1_000_000]);
        self::assertSame(1_000_000, $lastPage['meta']['page']);

        $this->assertError(
            $this->request('GET', '/api/cats', null, ['page' => 1_000_001]),
            400,
            'invalid_query',
        );
    }

    public function testEmptyPaginationParamsUseDefaults(): void
    {
        $body = $this->json('GET', '/api/cats', null, ['page' => '', 'per_page' => '']);

        self::assertSame(1, $body['meta']['page']);
        self::assertSame(10, $body['meta']['per_page']);
    }

    public function testHeadNeverReturnsBody(): void
    {
        $this->createCat(['name' => 'Пушок']);

        $success = $this->request('HEAD', '/api/cats');
        self::assertSame(200, $success->status);
        self::assertSame('', $success->body);

        $notFound = $this->request('HEAD', '/api/cats/999999');
        self::assertSame(404, $notFound->status);
        self::assertSame('', $notFound->body);
        self::assertArrayHasKey('X-Request-Id', $notFound->headers);

        $unknownRoute = $this->request('HEAD', '/api/unknown');
        self::assertSame(404, $unknownRoute->status);
        self::assertSame('', $unknownRoute->body);

        $invalidQuery = $this->request('HEAD', '/api/cats', null, ['page' => 0]);
        self::assertSame(400, $invalidQuery->status);
        self::assertSame('', $invalidQuery->body);

        $methodNotAllowed = $this->request('HEAD', '/cats');
        self::assertSame(405, $methodNotAllowed->status);
        self::assertSame('', $methodNotAllowed->body);
        self::assertArrayHasKey('Allow', $methodNotAllowed->headers);
    }
}
