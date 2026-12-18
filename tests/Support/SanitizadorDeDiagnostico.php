<?php

namespace Tests\Support;

/**
 * Remove segredos de textos de diagnóstico (stderr dos filhos, mensagens de exceção) ANTES de truncá-los ou exibi-los.
 * Truncar não sanitiza: um segredo pode estar no começo do texto. Aqui os valores sensíveis do ambiente do processo e
 * os padrões conhecidos (token Sanctum, Bearer, DSN com senha, `password=`) são substituídos por marcadores.
 */
final class SanitizadorDeDiagnostico
{
    /** Variáveis de ambiente cujo valor nunca deve aparecer em diagnóstico. */
    private const NOMES_SENSIVEIS = '/(PASSWORD|SECRET|KEY|TOKEN|USERNAME|HOST|URL)$/i';

    /**
     * @param  list<string>  $segredosExtras  valores adicionais conhecidos pelo chamador (ex.: senha efetiva do pai)
     */
    public static function sanitizar(string $texto, array $segredosExtras = []): string
    {
        $segredos = $segredosExtras;

        foreach (array_merge(getenv() ?: [], $_ENV, $_SERVER) as $nome => $valor) {
            if (is_string($nome) && is_string($valor) && preg_match(self::NOMES_SENSIVEIS, $nome)) {
                $segredos[] = $valor;
            }
        }

        // Os mais longos primeiro, para que um segredo contido em outro não deixe sobras. Valores curtos demais são ignorados.
        $segredos = array_filter(array_unique($segredos), fn ($valor) => is_string($valor) && strlen($valor) >= 3);
        usort($segredos, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        foreach ($segredos as $segredo) {
            $texto = str_replace($segredo, '[removido]', $texto);
        }

        $padroes = [
            '/\b\d+\|[A-Za-z0-9]{16,}\b/' => '[token-removido]',
            '/Bearer\s+\S+/i' => 'Bearer [removido]',
            '/(password|passwd|pwd)\s*[=:]\s*\S+/i' => '$1=[removido]',
            '#://[^/\s:@]+:[^@\s]+@#' => '://[removido]@',
        ];

        return (string) preg_replace(array_keys($padroes), array_values($padroes), $texto);
    }

    /** Diagnóstico controlado de uma exceção: só a classe e a mensagem sanitizada e truncada, sem a pilha nem os argumentos. */
    public static function resumirExcecao(\Throwable $e, int $limite = 300): string
    {
        return mb_substr(self::sanitizar(get_class($e).': '.$e->getMessage()), 0, $limite);
    }
}
