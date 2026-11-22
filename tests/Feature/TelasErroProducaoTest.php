<?php

namespace Tests\Feature;

use App\Models\Divida;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * Com APP_ENV=production e APP_DEBUG=false, as telas de erro nao podem expor mensagem de
 * excecao, classe, caminho de arquivo, stack trace, SQL ou nome do banco (preparacao da coleta).
 */
class TelasErroProducaoTest extends TestCase
{
    use RefreshDatabase;

    private const SEGREDO = 'SEGREDO_INTERNO_xyz';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'production';
        config(['app.debug' => false]);

        Route::middleware('web')->get('/_teste/explode', fn () => throw new RuntimeException(self::SEGREDO));
        Route::middleware('web')->get('/_teste/sql', fn () => \DB::select('select * from tabela_inexistente_'.self::SEGREDO));
    }

    private function assertSemVazamento($resposta): void
    {
        $html = $resposta->getContent();
        foreach ([self::SEGREDO, 'RuntimeException', 'QueryException', 'SQLSTATE', 'Stack trace',
            base_path(), '.php', 'vendor/laravel', config('database.connections.pgsql.database'),
            'Whoops', 'Ignition'] as $proibido) {
            $this->assertStringNotContainsString($proibido, $html, "A resposta vazou: {$proibido}");
        }
    }

    public function test_ambiente_esta_em_producao_sem_debug(): void
    {
        $this->assertTrue(app()->isProduction());
        $this->assertFalse(config('app.debug'));
    }

    public function test_excecao_mostra_tela_500_generica(): void
    {
        $r = $this->get('/_teste/explode')->assertStatus(500)->assertSee('Ocorreu um erro interno');
        $this->assertSemVazamento($r);
    }

    public function test_erro_de_sql_mostra_tela_500_generica(): void
    {
        $r = $this->get('/_teste/sql')->assertStatus(500)->assertSee('Ocorreu um erro interno');
        $this->assertSemVazamento($r);
    }

    public function test_erro_em_requisicao_json_nao_vaza(): void
    {
        $r = $this->getJson('/_teste/explode')->assertStatus(500)->assertExactJson(['message' => 'Server Error']);
        $this->assertSemVazamento($r);
    }

    public function test_404_generico(): void
    {
        $this->assertSemVazamento($this->get('/rota-que-nao-existe')->assertNotFound());
    }

    public function test_recurso_de_outro_usuario_nao_vaza(): void
    {
        $dono = User::factory()->create();
        $divida = Divida::create([
            'user_id' => $dono->id, 'descricao' => 'Dívida secreta do dono', 'valor_principal' => 100,
            'credor' => 'Credor secreto', 'data_inicio' => '2026-01-01', 'saldo_devedor_atual' => 100,
        ]);

        $r = $this->actingAs(User::factory()->create())->get(route('dividas.relatorio', $divida));
        $this->assertContains($r->status(), [403, 404]);
        $r->assertDontSee('Dívida secreta do dono')->assertDontSee('Credor secreto');
        $this->assertSemVazamento($r);
    }

    public function test_metodo_nao_permitido_nao_vaza(): void
    {
        $this->assertSemVazamento($this->delete('/dashboard')->assertStatus(405));
    }
}
