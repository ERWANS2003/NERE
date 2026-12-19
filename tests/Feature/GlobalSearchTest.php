<?php

use App\Models\KnowledgeArticle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function searchableArticle(array $attributes = []): KnowledgeArticle
{
    return KnowledgeArticle::query()->create([
        'title' => 'Connexion au VPN',
        'slug' => 'connexion-au-vpn',
        'summary' => 'Se connecter à distance.',
        'content' => 'Texte complet du guide.',
        'category' => 'access',
        'keywords' => 'distance',
        'is_published' => true,
        ...$attributes,
    ]);
}

it('indexes published articles without reading their full content', function () {
    $article = searchableArticle();
    searchableArticle(['title' => 'Brouillon', 'slug' => 'brouillon', 'is_published' => false]);

    DB::enableQueryLog();

    $this->actingAs(User::factory()->create())
        ->getJson(route('api.search.data'))
        ->assertOk()
        ->assertJsonFragment([
            'id' => 'knowledge-article-'.$article->id,
            'type' => 'page',
            'title' => 'Connexion au VPN',
            'description' => 'Se connecter à distance.',
            'url' => route('intranet.knowledge-base.show', $article),
            'tags' => 'distance access',
        ])
        ->assertJsonMissing(['title' => 'Brouillon'])
        ->assertDontSee('Texte complet du guide.');

    $query = collect(DB::getQueryLog())->pluck('query')->first(fn (string $sql) => str_contains($sql, 'knowledge_articles'));

    expect($query)->toContain('"summary"')->not->toContain('*')->not->toContain('"content"');
});

it('refuses the search index to guests', function () {
    $this->getJson(route('api.search.data'))->assertUnauthorized();
});

it('renders the search modal as an accessible dialog with its loading and error states', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('intranet.dashboard'))
        ->assertOk()
        ->assertSee('aria-label="Recherche globale"', false)
        ->assertSee('role="listbox"', false)
        ->assertSee('Tapez au moins 2 caractères')
        ->assertSee('Chargement de la recherche...')
        ->assertSee('La recherche est momentanément indisponible');
});
