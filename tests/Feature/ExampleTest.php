<?php

test('returns a successful response', function () {
    $response = $this->get(route('home'));

    $response->assertOk()
        ->assertSeeHtml('href="'.asset('images/logo.png').'"');
    expect(getimagesize(public_path('images/logo.png'))['mime'])->toBe('image/png');
});
