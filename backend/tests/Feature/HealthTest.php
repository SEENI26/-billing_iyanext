<?php

it('reports that the API and database are up', function () {
    $this->getJson('/api/v1/health')->assertOk()->assertExactJson(['status' => 'ok', 'database' => 'ok']);
});

it('uses one error shape', function () {
    $this->getJson('/api/v1/nope')->assertNotFound()->assertJsonPath('code', 'not_found')->assertJsonStructure(['message', 'code', 'errors']);
});
