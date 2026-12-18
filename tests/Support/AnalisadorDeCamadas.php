<?php

namespace Tests\Support;

/**
 * Varredura de código-fonte das camadas (Plano R9 e Constituição II).
 *
 * Procura, FORA dos Repositories, operações diretas de acesso a dados: chamadas estáticas em Models,
 * persistência, carregamento de relações, locks, transações e tokens do Sanctum. Chamadas cujo receptor termina em
 * "Repository" (Services chamando Repositories) são o caminho legítimo. A exceção para receptores terminados em "Service"
 * vale APENAS para `create` e `update` (Controllers chamando métodos de negócio dos Services); qualquer outro método de
 * dados (save, createToken, load, newQuery...) continua proibido, mesmo com esse sufixo. Variáveis que a própria varredura
 * reconhece como Model (atribuídas por `new Model`/`Model::...` ou tipadas com um Model importado) nunca são isentas,
 * qualquer que seja o nome. A convenção de nomes evita falsos positivos e NÃO substitui a revisão das responsabilidades. Models usados como
 * tipos, leitura de atributos já carregados e `Model::class` não são operações de dados.
 */
class AnalisadorDeCamadas
{
    /** Métodos de persistência, relação, lock, transação e token chamados em um receptor. */
    private const METODOS = [
        'save', 'update', 'delete', 'forceDelete', 'restore', 'fill', 'forceFill', 'create', 'updateOrCreate', 'firstOrCreate',
        'load', 'loadMissing', 'refresh', 'fresh', 'newQuery', 'lockForUpdate', 'sharedLock',
        'transaction', 'beginTransaction', 'commit', 'rollBack', 'increment', 'decrement', 'touch', 'push',
        'associate', 'dissociate', 'attach', 'detach', 'sync',
        'tokens', 'createToken', 'currentAccessToken', 'withAccessToken',
    ];

    /** Únicos métodos que um receptor terminado em "Service" pode chamar sem ser violação. */
    private const METODOS_DE_NEGOCIO_DE_SERVICE = ['create', 'update'];

    /**
     * @param  list<string>  $arquivos
     * @return list<string> violações no formato "arquivo:linha: descrição"
     */
    public function varrer(array $arquivos): array
    {
        $violacoes = [];

        foreach ($arquivos as $arquivo) {
            array_push($violacoes, ...$this->varrerCodigo(file_get_contents($arquivo), $this->relativo($arquivo)));
        }

        return $violacoes;
    }

    /**
     * @return list<string>
     */
    public function varrerCodigo(string $codigo, string $nome = 'trecho'): array
    {
        $codigo = $this->semComentarios($codigo);
        $violacoes = [];

        // 1) Chamadas estáticas em classes de Model importadas (Model::query(), Model::create()...); Model::class é permitido.
        foreach ($this->modelsImportados($codigo) as $model) {
            if (preg_match_all('/(?<![\\\\\w])'.preg_quote($model, '/').'::(?!class\b)(\w+)/', $codigo, $achados, PREG_OFFSET_CAPTURE)) {
                foreach ($achados[0] as $i => [$texto, $posicao]) {
                    $violacoes[] = "{$nome}:{$this->linha($codigo, $posicao)}: chamada estática {$model}::{$achados[1][$i][0]}() fora de um Repository";
                }
            }
        }

        // 2) Facades de banco e Eloquent por nome completo.
        if (preg_match_all('/(?<![\\\\\w])DB::\w+|\\\\?App\\\\Models\\\\\w+::(?!class\b)\w+|\\\\?Laravel\\\\Sanctum\\\\\w+::(?!class\b)\w+/', $codigo, $achados, PREG_OFFSET_CAPTURE)) {
            foreach ($achados[0] as [$texto, $posicao]) {
                $violacoes[] = "{$nome}:{$this->linha($codigo, $posicao)}: acesso direto a dados {$texto}";
            }
        }

        // 3) Métodos de dados chamados em receptores que não terminam em "Repository".
        $metodos = implode('|', self::METODOS);
        $variaveisDeModel = $this->variaveisDeModel($codigo);

        if (preg_match_all('/(?<receptor>[$\w\\\\][\w$\\\\>\-\[\]\'"()]*?)\s*(?:->|\?->)\s*(?<metodo>'.$metodos.')\s*\(/', $codigo, $achados, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($achados as $achado) {
                $receptor = $achado['receptor'][0];

                $ehModel = in_array($receptor, $variaveisDeModel, true);
                $metodo = $achado['metodo'][0];

                if (! $ehModel && (str_ends_with($receptor, 'Repository')
                    || (str_ends_with($receptor, 'Service') && in_array($metodo, self::METODOS_DE_NEGOCIO_DE_SERVICE, true)))) {
                    continue;
                }

                $violacoes[] = "{$nome}:{$this->linha($codigo, $achado['metodo'][1])}: ->{$achado['metodo'][0]}() em receptor que não é um Repository ({$receptor})";
            }
        }

        return array_values(array_unique($violacoes));
    }

    /**
     * @return list<string> nomes curtos dos Models importados via `use App\Models\X;`
     */
    private function modelsImportados(string $codigo): array
    {
        preg_match_all('/^use\s+App\\\\Models\\\\(\w+)(?:\s+as\s+(\w+))?;/m', $codigo, $achados, PREG_SET_ORDER);

        return array_map(fn (array $achado) => $achado[2] ?? $achado[1], $achados);
    }

    /**
     * @return list<string> variáveis (`$x`) que a varredura sabe serem Models: `$x = new Model`, `$x = Model::...` ou `Model $x`
     */
    private function variaveisDeModel(string $codigo): array
    {
        $variaveis = [];

        foreach ($this->modelsImportados($codigo) as $model) {
            $nome = preg_quote($model, '/');
            preg_match_all('/(\$\w+)\s*=\s*(?:new\s+)?'.$nome.'\b/', $codigo, $atribuidas);
            preg_match_all('/(?<![\\\w])'.$nome.'\s+(\$\w+)/', $codigo, $tipadas);
            array_push($variaveis, ...$atribuidas[1], ...$tipadas[1]);
        }

        return array_values(array_unique($variaveis));
    }

    private function semComentarios(string $codigo): string
    {
        $resultado = '';

        foreach (token_get_all($codigo) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    $resultado .= str_repeat("\n", substr_count($token[1], "\n"));

                    continue;
                }

                // Cadeias de caracteres não são código executável: neutraliza sem mudar a numeração de linhas.
                if ($token[0] === T_CONSTANT_ENCAPSED_STRING) {
                    $resultado .= "''".str_repeat("\n", substr_count($token[1], "\n"));

                    continue;
                }

                $resultado .= $token[1];

                continue;
            }

            $resultado .= $token;
        }

        return $resultado;
    }

    private function linha(string $codigo, int $posicao): int
    {
        return substr_count(substr($codigo, 0, $posicao), "\n") + 1;
    }

    private function relativo(string $arquivo): string
    {
        return ltrim(str_replace(dirname(__DIR__, 2), '', $arquivo), '/');
    }
}
