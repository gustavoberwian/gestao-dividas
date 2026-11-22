<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ContasColetaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Roteiro da coleta (T1 a T6) executado num unico mes, numa conta nova criada pelo
 * ContasColetaSeeder, somente pelas rotas HTTP e com valores digitados como na tela.
 * Esperado pelo pesquisador: saldo 9.150,00, juros do mes 150,00 e Renda Livre Real 3.000,00.
 */
class RoteiroColetaT1T6Test extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-22 10:00', 'America/Sao_Paulo'));
        config(['coleta.senha' => 'senha-de-teste-123']); // valor so de teste
        $this->seed(ContasColetaSeeder::class);
        $this->user = User::where('email', 'teste01@exemplo.com')->sole();
        $this->post('/login', ['email' => 'teste01@exemplo.com', 'password' => 'senha-de-teste-123']);
        $this->assertAuthenticatedAs($this->user);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** T1 a T5 de um mes; devolve a URL do relatorio da divida. */
    private function executarT1aT5(): string
    {
        // T1: renda
        $this->from('/dashboard')->put('/perfil/renda', ['renda_mensal' => 'R$ 5.000,00'])->assertSessionHasNoErrors();

        // T2: divida
        $this->from('/dividas')->post('/dividas', [
            '_form' => 'modalNovaDivida', 'descricao' => 'Empréstimo', 'credor' => 'Banco X',
            'valor_principal' => 'R$ 10.000,00', 'data_inicio' => '2026-11-01',
        ])->assertSessionHasNoErrors();
        $divida = $this->user->dividas()->sole();
        $relatorio = route('dividas.relatorio', $divida);

        // T3: parcela de R$ 1.000,00 no mes corrente, marcar paga, taxa "1,5"
        $this->from($relatorio)->post(route('dividas.parcelas.store', $divida), [
            '_form' => 'modalNovaParcela', 'numero_parcela' => 1, 'valor' => 'R$ 1.000,00', 'data_vencimento' => '2026-11-10',
        ])->assertSessionHasNoErrors();
        $this->from($relatorio)->patch(route('parcelas.pagar', $divida->parcelas()->sole()));
        $this->from($relatorio)->post(route('dividas.juros.store', $divida), [
            '_form' => 'modalNovaTaxa', 'mes_referencia' => '2026-11-01', 'taxa_juros' => '1,5',
        ])->assertSessionHasNoErrors();

        // T4: saldo e juros do mes no relatorio
        $this->assertSame('9150.00', $divida->fresh()->saldo_devedor_atual);
        $this->get($relatorio)->assertOk()
            ->assertSeeInOrder(['11/2026', '1,50%', 'R$ 150,00', 'R$ 9.150,00']);

        // T5: cartao e fatura aberta de R$ 1.200,00
        $this->from('/cartoes')->post('/cartoes', [
            '_form' => 'modalNovoCartao', 'nome_cartao' => 'Cartão', 'limite' => 'R$ 3.000,00', 'dia_fechamento' => '3', 'dia_vencimento' => '10',
        ])->assertSessionHasNoErrors();
        $cartao = $this->user->cartoesCredito()->sole();
        $this->from(route('cartoes.show', $cartao))->post('/faturas', [
            '_form' => 'modalNovaFatura', 'cartao_credito_id' => $cartao->id, 'mes_referencia' => '2026-11-01', 'valor_total' => 'R$ 1.200,00',
        ])->assertSessionHasNoErrors();

        return $relatorio;
    }

    // Roteiro literal: a unica parcela do mes ja foi paga em T3, entao nada fica pendente.
    public function test_roteiro_literal_da_renda_livre_real_de_3800(): void
    {
        $this->executarT1aT5();

        // T6: 5.000,00 - 1.200,00 (fatura aberta) - 0,00 (parcelas pendentes) = 3.800,00
        $dashboard = $this->get('/dashboard')->assertOk();
        $this->assertEqualsWithDelta(3800.00, $dashboard->viewData('saldoDisponivel'), 0.01);
        $dashboard->assertSee('Renda Livre Real')->assertSee('R$ 3.800,00');
    }

    // Para chegar em 3.000,00 (C5) e preciso haver R$ 800,00 de parcelas de divida pendentes no mes.
    public function test_com_parcela_pendente_de_800_a_renda_livre_real_e_3000(): void
    {
        $relatorio = $this->executarT1aT5();
        $divida = $this->user->dividas()->sole();

        $this->from($relatorio)->post(route('dividas.parcelas.store', $divida), [
            '_form' => 'modalNovaParcela', 'numero_parcela' => 2, 'valor' => 'R$ 800,00', 'data_vencimento' => '2026-11-25',
        ])->assertSessionHasNoErrors();

        // parcela pendente nao altera o saldo devedor (so pagamentos entram em P)
        $this->assertSame('9150.00', $divida->fresh()->saldo_devedor_atual);

        $dashboard = $this->get('/dashboard')->assertOk();
        $this->assertEqualsWithDelta(3000.00, $dashboard->viewData('saldoDisponivel'), 0.01);
        $dashboard->assertSee('R$ 3.000,00');
    }
}
