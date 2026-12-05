<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../precos.php';
function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function rejects(callable $fn): void { try { $fn(); } catch (InvalidArgumentException $e) { return; } throw new RuntimeException('Entrada inválida aceita'); }
$c = catalogo();
check(count($c['hospedagens']) + count($c['servicos']) + count($c['restaurante']) === 28, '28 produtos');
$h = array_column($c['hospedagens'], 'nome');
check(calcular_reserva($h[0], 2, 2, ['Tirolesa'=>2, 'Day Spa'=>1])['total'] === 2045.0, 'Diária por acomodação e serviços por quantidade');
check(calcular_reserva($h[1], 4, 3, [])['total'] === 4200.0, 'Quarto para quatro');
check(calcular_reserva($h[2], 2, 2, [])['total'] === 1900.0, 'Chalé diária');
foreach ([3=>3000,4=>6500,5=>4500] as $index=>$price) {
    check(calcular_reserva($h[$index], 2, 4, [])['total'] === (float)$price, 'Preço do pacote');
    rejects(fn()=>calcular_reserva($h[$index], 2, 5, []));
}
rejects(fn()=>calcular_reserva($h[2], 3, 2, []));
rejects(fn()=>calcular_reserva($h[0], 3, 2, []));
rejects(fn()=>calcular_reserva($h[0], 2, 0, []));
rejects(fn()=>calcular_reserva($h[0], 2, 1, ['Pesca esportiva'=>1]));
rejects(fn()=>calcular_reserva($h[0], 2, 1, ['Tirolesa'=>-1]));
rejects(fn()=>calcular_reserva($h[0], 2, 1, ['Tirolesa'=>1.5]));
check(calcular_reserva('Sem hospedagem', 2, 0, ['Day Use'=>2, 'Serviço de Piscina'=>1])['total'] === 245.0, 'Visita sem pernoite');
check(calcular_reserva('Sem hospedagem', 8, 0, ['Evento Corporativo'=>1])['total'] === 2500.0, 'Evento por locação');
check(calcular_restaurante('Café da manhã', 3)['total'] === 149.7, 'Café da manhã');
foreach (['Almoço','Jantar'] as $meal) {
    $r = calcular_restaurante($meal, 5);
    check($r['total'] === null && $r['preco'] === 77.99 && $r['unidade'] === 'kg', 'Refeição por quilo sem total inventado');
}
echo "OK: catálogo, diárias, pacotes, capacidades, quantidades, visitas e restaurante.\n";
