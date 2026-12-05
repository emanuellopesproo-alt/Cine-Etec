<?php
require_once __DIR__ . '/config.php';

$sessaoId = (int) ($_GET['sessao'] ?? $_POST['sessao_id'] ?? 0);

$stmt = db()->prepare('SELECT * FROM sessao_filme WHERE id = ? AND ativo = 1 LIMIT 1');
$stmt->execute([$sessaoId]);
$sessao = $stmt->fetch();

if (!$sessao) {
    set_flash('Sessão não encontrada ou indisponível.', 'warning');
    redirect('index.php');
}

$errors = [];
$compradorNome = '';
$compradorTelefone = '';
$compradorCurso = 'info';
$compradorAno = 1;
$pixCodigo = '';
$assentosSelecionados = [];
$capacidade = capacidade_sessao($sessao['capacidade']);
$vagas = vagas_disponiveis((int) $sessao['id'], $capacidade);
$assentosIndisponiveis = assentos_indisponiveis((int) $sessao['id']);
$pixKey = pix_copia_cola($sessao);
$codigoAcesso = novo_codigo_acesso();
$pixPayloadInicial = pix_payload($pixKey, $sessao['pix_titular'] ?: 'CineEtec', 0.0, $codigoAcesso);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $compradorNome = trim((string) ($_POST['comprador_nome'] ?? ''));
    $compradorTelefone = trim((string) ($_POST['comprador_telefone'] ?? ''));
    $compradorCurso = (string) ($_POST['comprador_curso'] ?? '');
    $compradorAno = (int) ($_POST['comprador_ano'] ?? 0);
    $pixCodigo = trim((string) ($_POST['pix_codigo'] ?? ''));
    $codigoAcessoPost = strtoupper(trim((string) ($_POST['codigo_acesso'] ?? '')));
    $codigoAcesso = preg_match('/^[A-Z0-9]{8,32}$/', $codigoAcessoPost) ? $codigoAcessoPost : novo_codigo_acesso();
    $confirmouPix = isset($_POST['pix_pago']);
    $assentosSelecionados = array_map('intval', (array) ($_POST['assentos'] ?? []));
    $assentosSelecionados = array_values(array_unique(array_filter(
        $assentosSelecionados,
        static fn (int $assento): bool => $assento >= 1 && $assento <= $capacidade
    )));
    sort($assentosSelecionados);
    $quantidade = count($assentosSelecionados);

    if (mb_strlen($compradorNome) < 3) {
        $errors[] = 'Informe seu nome completo.';
    }

    if (!telefone_valido($compradorTelefone)) {
        $errors[] = 'Informe um telefone valido com DDD para receber mensagens pelo WhatsApp. Use o formato: (DDD) 9XXXX-XXXX';
    } else {
        $telefoneNorm = telefone_normalizado($compradorTelefone);
        $ddd = (int) substr($telefoneNorm, 2, 2);
        $numCel = substr($telefoneNorm, 4);
        if ($ddd < 11 || $ddd > 99) {
            $errors[] = 'DDD inválido (' . $ddd . '). O DDD deve estar entre 11 e 99.';
        }
        if (strlen($numCel) !== 9 || $numCel[0] !== '9') {
            $errors[] = 'Número de celular inválido. Use o formato com 9 dígitos: 9XXXX-XXXX.';
        }
        $repeatCheck = db()->prepare(
            "SELECT COUNT(*) FROM pedidos_ingresso
             WHERE sessao_id = ?
               AND comprador_telefone = ?
               AND status IN ('pendente', 'pago')"
        );
        $repeatCheck->execute([$sessaoId, $telefoneNorm]);
        if ((int) $repeatCheck->fetchColumn() > 0) {
            $errors[] = 'Este telefone já possui um pedido ativo para esta sessão.';
        }
        $dddValidos = [
            11,12,13,14,15,16,17,18,19,
            21,22,24,27,28,
            31,32,33,34,35,37,38,
            41,42,43,44,45,46,47,48,49,
            51,53,54,55,61,62,63,64,65,66,67,68,69,
            71,73,74,75,77,79,
            81,82,83,84,85,86,87,88,89,
            91,92,93,94,95,96,97,98,99
        ];
        if (!in_array($ddd, $dddValidos, true)) {
            $errors[] = 'DDD ' . $ddd . ' não é um DDD válido no Brasil.';
        }
        $primeirosDdds = [
            11 => 'SP Capital', 12 => 'SP Interior', 13 => 'SP Interior', 14 => 'SP Interior', 15 => 'SP Interior',
            16 => 'SP Interior', 17 => 'SP Interior', 18 => 'SP Interior', 19 => 'SP Interior',
            21 => 'RJ Capital', 22 => 'RJ Interior', 24 => 'RJ Interior', 27 => 'ES', 28 => 'ES',
            31 => 'BH', 32 => 'BH Interior', 33 => 'BH Interior', 34 => 'BH Interior', 35 => 'BH Interior',
            37 => 'MG Interior', 38 => 'MG Interior',
            41 => 'Salvador', 42 => 'BA Interior', 43 => 'BA Interior', 44 => 'BA Interior',
            45 => 'BA Interior', 46 => 'BA Interior', 47 => 'SC Interior', 48 => 'SC Capital', 49 => 'SC Interior',
            51 => 'POA', 53 => 'RS Interior', 54 => 'RS Interior', 55 => 'RS Interior',
            61 => 'DF', 62 => 'GO Capital', 63 => 'TO', 64 => 'GO Interior', 65 => 'MT',
            66 => 'MS', 67 => 'MS', 68 => 'AC', 69 => 'RO',
            71 => 'Salvador', 73 => 'BA Interior', 74 => 'BA Interior', 75 => 'BA Interior',
            77 => 'BA Interior', 79 => 'SE',
            81 => 'Recife', 82 => 'AL', 83 => 'PB', 84 => 'RN', 85 => 'CE Capital',
            86 => 'CE Interior', 87 => 'PE Interior', 88 => 'CE Interior', 89 => 'PI',
            91 => 'PA Capital', 92 => 'AM Capital', 93 => 'PA Interior', 94 => 'PA Interior',
            95 => 'RR', 96 => 'AM Interior', 97 => 'AM Interior', 98 => 'MA Capital', 99 => 'MA Interior'
        ];
        $cidadeDDD = $primeirosDdds[$ddd] ?? 'Brasil';
    }

    if (!array_key_exists($compradorCurso, cursos())) {
        $errors[] = 'Escolha um curso válido.';
    }

    if (!array_key_exists($compradorAno, anos_curso())) {
        $errors[] = 'Escolha um ano válido.';
    }

    if ($quantidade < 1) {
        $errors[] = 'Escolha pelo menos 1 assento.';
    }

    if ($quantidade > $vagas) {
        $errors[] = 'Só restam ' . $vagas . ' assento(s) pagos disponíveis para essa sessão.';
    }

    foreach ($assentosSelecionados as $assento) {
        if (isset($assentosIndisponiveis[$assento])) {
            $errors[] = 'O assento ' . assento_label($assento) . ' já está reservado por outra pessoa.';
            break;
        }
    }

    if (strlen($pixCodigo) < 4) {
        $errors[] = 'Informe o identificador do Pix ou uma referência do comprovante.';
    }

    if (!$confirmouPix) {
        $errors[] = 'Confirme que você já fez o Pix antes de enviar para verificação.';
    }

    if (!$errors) {
        $pdo = db();

        try {
            $pdo->beginTransaction();

            $lock = $pdo->prepare('SELECT * FROM sessao_filme WHERE id = ? AND ativo = 1 FOR UPDATE');
            $lock->execute([$sessaoId]);
            $sessaoTravada = $lock->fetch();

            if (!$sessaoTravada) {
                throw new RuntimeException('Sessão indisponível.');
            }

            $capacidadeTravada = capacidade_sessao($sessaoTravada['capacidade']);
            foreach ($assentosSelecionados as $assento) {
                if ($assento > $capacidadeTravada) {
                    throw new RuntimeException('O assento ' . assento_label($assento) . ' não existe nessa sessão.');
                }
            }

            $bloqueados = assentos_bloqueados_na_lista($sessaoId, $assentosSelecionados);
            if ($bloqueados) {
                throw new RuntimeException('Assento(s) bloqueado(s) pela organizacao: ' . implode(', ', array_map('assento_label', $bloqueados)) . '.');
            }

            $reservadosStmt = $pdo->prepare("SELECT COALESCE(SUM(quantidade), 0) FROM pedidos_ingresso WHERE sessao_id = ? AND status = 'pago'");
            $reservadosStmt->execute([$sessaoId]);
            $reservados = (int) $reservadosStmt->fetchColumn();
            $bloqueiosAgora = count(array_filter(
                array_keys(assentos_bloqueados($sessaoId)),
                static fn (int $assento): bool => $assento <= $capacidadeTravada
            ));
            $vagasAgora = max(0, $capacidadeTravada - $reservados - $bloqueiosAgora);

            if ($quantidade > $vagasAgora) {
                throw new RuntimeException('As vagas pagas acabaram durante a compra. Restam ' . $vagasAgora . '.');
            }

            $placeholders = implode(',', array_fill(0, count($assentosSelecionados), '?'));
            $assentosStmt = $pdo->prepare(
                "SELECT pa.assento_numero
                 FROM pedido_assentos pa
                 INNER JOIN pedidos_ingresso p ON p.id = pa.pedido_id
                 WHERE pa.sessao_id = ?
                   AND p.status = 'pago'
                   AND pa.assento_numero IN ($placeholders)"
            );
            $assentosStmt->execute([$sessaoId, ...$assentosSelecionados]);
            $conflitos = $assentosStmt->fetchAll(PDO::FETCH_COLUMN);

            if ($conflitos) {
                throw new RuntimeException('Assento(s) já pago(s): ' . implode(', ', array_map('assento_label', $conflitos)) . '.');
            }

            $valorTotal = (float) $sessaoTravada['preco'] * $quantidade;
            $pixTxid = $codigoAcesso;
            $insert = $pdo->prepare(
                'INSERT INTO pedidos_ingresso
                    (usuario_id, sessao_id, comprador_nome, comprador_telefone, comprador_curso, comprador_ano, quantidade, valor_total, pix_codigo, codigo_acesso, pix_txid)
                 VALUES
                    (NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $insert->execute([$sessaoId, $compradorNome, telefone_normalizado($compradorTelefone), $compradorCurso, $compradorAno, $quantidade, $valorTotal, $pixCodigo, $codigoAcesso, $pixTxid]);
            $pedidoId = (int) $pdo->lastInsertId();

            $assentoInsert = $pdo->prepare('INSERT INTO pedido_assentos (pedido_id, sessao_id, assento_numero) VALUES (?, ?, ?)');
            foreach ($assentosSelecionados as $assento) {
                $assentoInsert->execute([$pedidoId, $sessaoId, $assento]);
            }

            $pdo->commit();
            redirect('pedido.php?codigo=' . urlencode($codigoAcesso));
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = $exception->getMessage();
        }
    }

    $assentosIndisponiveis = assentos_indisponiveis((int) $sessao['id']);
    $vagas = vagas_disponiveis((int) $sessao['id'], $capacidade);
}

$pixPayloadInicial = pix_payload($pixKey, $sessao['pix_titular'] ?: 'CineEtec', (float) $sessao['preco'] * count($assentosSelecionados), $codigoAcesso);

include __DIR__ . '/header.php';
?>

<section class="checkout-page">
    <div class="split-header">
        <div class="page-title">
            <h1>Escolha seu lugar</h1>
            <p>Informe seus dados, selecione os assentos e envie o Pix para verificação do admin.</p>
        </div>
        <a class="button secondary" href="index.php">Voltar</a>
    </div>

    <?php if ($errors): ?>
        <ul class="error-list">
            <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <form method="post" data-checkout-form>
        <?= csrf_field() ?>
        <input type="hidden" name="sessao_id" value="<?= (int) $sessao['id'] ?>">
        <input type="hidden" name="codigo_acesso" value="<?= e($codigoAcesso) ?>">

        <section class="checkout-grid">
            <div class="panel seat-panel">
                <div class="screen">Tela</div>

                <div class="seat-legend">
                    <span><i class="seat-dot free"></i> Livre</span>
                    <span><i class="seat-dot selected"></i> Selecionado</span>
                    <span><i class="seat-dot unavailable"></i> Pago ou bloqueado</span>
                </div>

                <div class="auditorium-map" aria-label="Mapa de assentos da sala">
                    <?php foreach (assentos_por_bloco() as $bloco => $assentosBloco): ?>
                        <?php
                        $fileiras = [];
                        foreach ($assentosBloco as $assentoInfo) {
                            $fileiras[$assentoInfo['fileira']][] = $assentoInfo;
                        }
                        ?>
                        <section class="seat-block" aria-label="Bloco <?= e($bloco) ?>">
                            <h2>Bloco <?= e($bloco) ?></h2>
                            <div class="seat-grid">
                                <?php foreach ($fileiras as $fileira => $assentosFileira): ?>
                                    <div class="row-label"><?= str_pad((string) $fileira, 2, '0', STR_PAD_LEFT) ?></div>
                                    <?php foreach ($assentosFileira as $assentoInfo): ?>
                                        <?php
                                        $assento = (int) $assentoInfo['numero'];
                                        $indisponivel = $assento > $capacidade || isset($assentosIndisponiveis[$assento]);
                                        $selecionado = in_array($assento, $assentosSelecionados, true);
                                        ?>
                                        <label class="seat <?= $indisponivel ? 'is-unavailable' : '' ?>" title="<?= e(assento_descricao($assento)) ?>">
                                            <input
                                                type="checkbox"
                                                name="assentos[]"
                                                value="<?= $assento ?>"
                                                <?= $selecionado && !$indisponivel ? 'checked' : '' ?>
                                                <?= $indisponivel ? 'disabled' : '' ?>
                                            >
                                            <span>
                                                <i class="seat-icon" aria-hidden="true"></i>
                                                <b><?= e(assento_label($assento)) ?></b>
                                            </span>
                                        </label>
                                    <?php endforeach; ?>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endforeach; ?>
                </div>
            </div>

            <aside class="panel payment-panel">
                <h2><?= e($sessao['filme']) ?></h2>

                <div class="summary-line"><span>Data</span><strong><?= date_br($sessao['data']) ?></strong></div>
                <div class="summary-line"><span>Horário</span><strong><?= time_br($sessao['horario_inicio']) ?> às <?= time_br($sessao['horario_termino']) ?></strong></div>
                <div class="summary-line"><span>Preço</span><strong><?= money_br($sessao['preco']) ?></strong></div>
                <div class="summary-line"><span>Livres</span><strong><?= $vagas ?></strong></div>

                <div class="seat-toolbar">
                    <div>
                        <span>Selecionados</span>
                        <strong data-selected-count><?= count($assentosSelecionados) ?></strong>
                    </div>
                    <div>
                        <span>Total</span>
                        <strong data-total data-price="<?= e((string) $sessao['preco']) ?>"><?= money_br((float) $sessao['preco'] * count($assentosSelecionados)) ?></strong>
                    </div>
                </div>

                <label>
                    Nome completo
                    <input name="comprador_nome" value="<?= e($compradorNome) ?>" required autocomplete="name">
                </label>

                <label>
                    Telefone com WhatsApp
                    <input type="tel" name="comprador_telefone" value="<?= e($compradorTelefone) ?>" placeholder="Ex: (16) 99999-9999" required autocomplete="tel">
                </label>

                <label>
                    Curso
                    <select name="comprador_curso" required>
                        <?php foreach (cursos() as $key => $label): ?>
                            <option value="<?= e($key) ?>" <?= $compradorCurso === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label>
                    Ano do curso
                    <select name="comprador_ano" required>
                        <?php foreach (anos_curso() as $key => $label): ?>
                            <option value="<?= (int) $key ?>" <?= (int) $compradorAno === (int) $key ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <div
                    class="pix-card"
                    data-pix-box
                    data-pix-key="<?= e($pixKey) ?>"
                    data-pix-merchant="<?= e($sessao['pix_titular'] ?: 'CineEtec') ?>"
                    data-pix-txid="<?= e($codigoAcesso) ?>"
                >
                    <div>
                        <strong>Pagamento Pix</strong>
                        <span>Escaneie o QR Code ou copie o código. Depois envie a referência para conferência.</span>
                    </div>
                    <img data-qr-code src="<?= e(pix_qr_url($pixPayloadInicial)) ?>" alt="QR Code Pix">
                    <textarea id="pixCopiaCola" readonly data-pix-code><?= e($pixPayloadInicial) ?></textarea>
                    <button type="button" class="secondary" data-copy-target="#pixCopiaCola">Copiar Pix</button>
                </div>

                <label>
                    Identificador ou referência do Pix
                    <input type="text" name="pix_codigo" value="<?= e($pixCodigo) ?>" placeholder="Ex: E2E..., nome no comprovante ou código" required>
                </label>

                <label class="checkbox">
                    <input type="checkbox" name="pix_pago" value="1" required>
                    Já fiz o Pix e quero enviar para verificação do admin
                </label>

                <button type="submit">Enviar para verificação</button>
                <p class="muted">O assento só fica garantido quando o pagamento for confirmado, pelo webhook Pix ou pelo admin.</p>
            </aside>
        </section>
    </form>
</section>

<?php include __DIR__ . '/footer.php'; ?>
