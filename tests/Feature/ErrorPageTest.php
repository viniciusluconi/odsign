<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Páginas de erro das telas em português (App\Support\ErrorPage), com a API mantendo o JSON. */
class ErrorPageTest extends TestCase
{
    public function test_invalid_signing_link_shows_the_error_page_in_portuguese(): void
    {
        $this->get(route('signing.show', str_repeat('x', 40)))
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 404)->where('message', 'Este link não vale mais ou está incompleto. Abra o convite mais recente que você recebeu ou peça ao remetente para enviar de novo.'));
    }

    public function test_unknown_page_shows_the_error_page_without_internal_names(): void
    {
        $this->get('/pagina-que-nao-existe-'.uniqid())
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 404)->where('message', null));
    }

    public function test_api_keeps_the_json_error(): void
    {
        $this->getJson('/api/v1/nao-existe')->assertNotFound()->assertJsonStructure(['message']);
    }

    public function test_validation_messages_are_in_portuguese(): void
    {
        $this->assertSame('Preencha o campo e-mail.', __('validation.required', ['attribute' => __('validation.attributes.email')]));
        $this->assertSame('pt_BR', app()->getLocale());
    }
}
