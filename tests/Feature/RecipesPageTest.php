<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class RecipesPageTest extends TestCase
{
    use DatabaseTransactions;

    public function test_guests_are_redirected_from_the_recipe_page(): void
    {
        $this->get('/recipes')->assertRedirect('/login');
    }

    public function test_authenticated_users_receive_the_private_spa_entry(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->create())->get('/recipes')
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('<div id="app"></div>', false);
    }

    public function test_unknown_recipe_page_paths_do_not_fall_through_to_the_spa(): void
    {
        $this->get('/recipes/missing')->assertNotFound()
            ->assertDontSee('<div id="app"></div>', false);
    }
}
