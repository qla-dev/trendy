<?php

namespace Tests\Feature;

use Tests\TestCase;

class EnalogPublicPagesTest extends TestCase
{
    public function test_app_links_are_public_and_show_the_correct_content(): void
    {
        foreach ([
            'about' => 'Od narudžbe do radnog naloga',
            'privacy' => 'OpenRouter',
            'terms' => 'Korištenje računa',
            'support' => 'Ne mogu se prijaviti',
            'delete-account' => 'mailto:info@qla.dev?subject=',
        ] as $page => $content) {
            $this->get('/'.$page.'?lang=bs')
                ->assertOk()
                ->assertSee($content, false)
                ->assertSee('lang="bs"', false)
                ->assertSee('mailto:info@qla.dev', false)
                ->assertSee('href="/privacy"', false)
                ->assertSee('href="/delete-account"', false);
            $this->assertGuest();
        }
    }
}
