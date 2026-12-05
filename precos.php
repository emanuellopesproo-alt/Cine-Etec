<?php
declare(strict_types=1);

function catalogo(): array
{
    static $dados;
    return $dados ??= json_decode(file_get_contents(__DIR__ . '/catalogo.json'), true, 512, JSON_THROW_ON_ERROR);
}

function calcular_reserva(string $tipo, int $pessoas, int $diarias, array $quantidades): array
{
    $catalogo = catalogo();
    $opcoes = array_column($catalogo['hospedagens'], null, 'nome');
    $semHospedagem = $tipo === 'Sem hospedagem';
    if (!$semHospedagem && !isset($opcoes[$tipo])) {
        throw new InvalidArgumentException('Selecione uma acomodação válida.');
    }
    if ($pessoas < 1 || $pessoas > 20 || $diarias < 0 || (!$semHospedagem && $diarias < 1)) {
        throw new InvalidArgumentException('Confira as datas e a quantidade de pessoas.');
    }
    $opcao = $opcoes[$tipo] ?? null;
    if ($opcao && isset($opcao['capacidade']) && $pessoas > $opcao['capacidade']) {
        throw new InvalidArgumentException('A quantidade de hóspedes excede a capacidade da acomodação. Solicite unidades separadas.');
    }
    if ($opcao && isset($opcao['noites']) && $diarias !== $opcao['noites']) {
        throw new InvalidArgumentException('O pacote de 5 dias corresponde a exatamente 4 noites. Ajuste as datas.');
    }
    $consulta = (bool)($opcao['consulta'] ?? false);
    $estadia = !$opcao ? 0 : $opcao['preco'] * (str_contains($opcao['unidade'], 'pacote') ? 1 : $diarias);
    $servicos = array_column($catalogo['servicos'], null, 'nome');
    $adicionais = 0;
    $itens = [];
    foreach ($quantidades as $nome => $qtd) {
        if (!isset($servicos[$nome]) || filter_var($qtd, FILTER_VALIDATE_INT) === false || $qtd < 0 || $qtd > 100) {
            throw new InvalidArgumentException('Serviço ou quantidade inválida.');
        }
        if ((int)$qtd === 0) continue;
        $item = $servicos[$nome];
        $adicionais += $item['preco'] * (int)$qtd;
        $itens[] = $nome . ' x ' . (int)$qtd . ' (R$ ' . number_format($item['preco'], 2, ',', '.') . ')';
        if ($item['categoria'] === 'Eventos') $consulta = true;
    }
    if ($semHospedagem && !$itens) throw new InvalidArgumentException('Selecione ao menos um serviço.');
    return ['estadia' => $estadia, 'servicos' => $adicionais, 'total' => round($estadia + $adicionais, 2), 'itens' => $itens, 'consulta' => $consulta];
}

function calcular_restaurante(string $servico, int $pessoas): array
{
    $opcoes = array_column(catalogo()['restaurante'], null, 'valor');
    if (!isset($opcoes[$servico]) || $pessoas < 1 || $pessoas > 20) throw new InvalidArgumentException('Serviço ou quantidade de pessoas inválida.');
    $item = $opcoes[$servico];
    return ['preco' => $item['preco'], 'unidade' => $item['unidade'], 'total' => $item['unidade'] === 'kg' ? null : round($pessoas * $item['preco'], 2)];
}
