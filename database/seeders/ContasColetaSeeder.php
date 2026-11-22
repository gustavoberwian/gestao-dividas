<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Contas ficticias para a coleta de dados da pesquisa (teste01@exemplo.com a teste10@exemplo.com),
 * todas sem renda, dividas ou cartoes. Uso:
 *
 *   php artisan db:seed --class=ContasColetaSeeder --force
 *
 * A senha vem de COLETA_SENHA no .env (config('coleta.senha')); sem ela, ou com menos de
 * 8 caracteres, o seeder aborta sem criar nada. A senha nunca e impressa na saida.
 * So roda no banco da coleta (gestao_dividas_coleta) ou nos testes automatizados.
 * E idempotente: conta que ja existe NAO e recriada nem apagada, para nao perder dados de um
 * participante se o seeder for executado de novo por engano. Nao e chamado pelo DatabaseSeeder.
 */
class ContasColetaSeeder extends Seeder
{
    public const BANCO = 'gestao_dividas_coleta';

    public const TOTAL = 10;

    public const SENHA_MINIMO = 8;

    /** @return list<string> */
    public static function emails(): array
    {
        return array_map(
            fn (int $n) => sprintf('teste%02d@exemplo.com', $n),
            range(1, self::TOTAL),
        );
    }

    public function run(): void
    {
        $banco = DB::connection()->getDatabaseName();
        if ($banco !== self::BANCO && ! app()->environment('testing')) {
            throw new RuntimeException(
                "ContasColetaSeeder só pode rodar no banco '".self::BANCO."' (banco atual: '{$banco}')."
            );
        }

        $senha = (string) config('coleta.senha');
        if (trim($senha) === '') {
            throw new RuntimeException(
                'COLETA_SENHA não definida. Defina COLETA_SENHA no .env (mínimo de '
                .self::SENHA_MINIMO.' caracteres) e rode "php artisan config:clear". Nenhuma conta foi criada.'
            );
        }
        if (mb_strlen($senha) < self::SENHA_MINIMO) {
            throw new RuntimeException(
                'COLETA_SENHA precisa ter no mínimo '.self::SENHA_MINIMO.' caracteres. Nenhuma conta foi criada.'
            );
        }

        foreach (self::emails() as $i => $email) {
            $user = User::firstOrCreate(['email' => $email], [
                'name' => sprintf('Participante %02d', $i + 1),
                'password' => $senha,
                'renda_mensal' => null,
                'email_verified_at' => now(),
            ]);

            $this->command?->line(($user->wasRecentlyCreated ? 'criada:   ' : 'já existe: ').$email);
        }

        $this->command?->info('Contas prontas. A senha é a definida em COLETA_SENHA.');
    }
}
