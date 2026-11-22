<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ContasColetaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ContasColetaSeederTest extends TestCase
{
    use RefreshDatabase;

    // valor so de teste; a senha real fica apenas no .env da coleta
    private const SENHA_TESTE = 'senha-de-teste-123';

    protected function setUp(): void
    {
        parent::setUp();
        config(['coleta.senha' => self::SENHA_TESTE]);
    }

    public function test_cria_dez_contas_limpas_que_conseguem_fazer_login(): void
    {
        $this->seed(ContasColetaSeeder::class);

        $contas = User::whereIn('email', ContasColetaSeeder::emails())->get();
        $this->assertCount(10, $contas);
        $this->assertSame('teste01@exemplo.com', ContasColetaSeeder::emails()[0]);
        $this->assertSame('teste10@exemplo.com', ContasColetaSeeder::emails()[9]);

        foreach ($contas as $conta) {
            $this->assertNull($conta->renda_mensal);
            $this->assertSame(0, $conta->dividas()->count());
            $this->assertSame(0, $conta->cartoesCredito()->count());
        }

        $this->post('/login', ['email' => 'teste07@exemplo.com', 'password' => self::SENHA_TESTE]);
        $this->assertAuthenticatedAs($contas->firstWhere('email', 'teste07@exemplo.com'));
    }

    public function test_rodar_de_novo_nao_duplica_nem_apaga_dados_de_participante(): void
    {
        $this->seed(ContasColetaSeeder::class);
        $conta = User::where('email', 'teste01@exemplo.com')->sole();
        $conta->dividas()->create([
            'descricao' => 'Dado do participante', 'valor_principal' => 100, 'credor' => 'X',
            'data_inicio' => '2026-01-01', 'saldo_devedor_atual' => 100,
        ]);

        $this->seed(ContasColetaSeeder::class);

        $this->assertSame(10, User::whereIn('email', ContasColetaSeeder::emails())->count());
        $this->assertDatabaseHas('dividas', ['descricao' => 'Dado do participante', 'user_id' => $conta->id]);
    }

    /** @return array<string, array{0: ?string}> */
    public static function senhasInvalidas(): array
    {
        return ['ausente' => [null], 'vazia' => [''], 'só espaços' => ['   '], 'curta (7)' => ['abc1234']];
    }

    #[DataProvider('senhasInvalidas')]
    public function test_aborta_sem_criar_contas_se_coleta_senha_invalida(?string $senha): void
    {
        config(['coleta.senha' => $senha]);

        try {
            $this->seed(ContasColetaSeeder::class);
            $this->fail('O seeder deveria ter abortado.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('COLETA_SENHA', $e->getMessage());
            $this->assertStringContainsString('Nenhuma conta foi criada', $e->getMessage());
        }

        $this->assertSame(0, User::whereIn('email', ContasColetaSeeder::emails())->count());
    }

    public function test_aceita_senha_com_exatamente_8_caracteres(): void
    {
        config(['coleta.senha' => 'abcd1234']);
        $this->seed(ContasColetaSeeder::class);

        $this->assertSame(10, User::whereIn('email', ContasColetaSeeder::emails())->count());
    }

    public function test_saida_do_comando_nao_mostra_a_senha(): void
    {
        $this->artisan('db:seed', ['--class' => ContasColetaSeeder::class])
            ->doesntExpectOutputToContain(self::SENHA_TESTE)
            ->expectsOutputToContain('teste01@exemplo.com')
            ->assertSuccessful();
    }

    public function test_recusa_rodar_fora_do_banco_da_coleta(): void
    {
        $this->app['env'] = 'local';

        $this->expectException(\RuntimeException::class);
        $this->seed(ContasColetaSeeder::class);
    }
}
