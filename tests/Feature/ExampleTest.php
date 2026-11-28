<?php

test('the home page redirects to the mahasiswa list', function () {
    $response = $this->get('/');

    $response->assertRedirect(route('mahasiswa.index'));
});
