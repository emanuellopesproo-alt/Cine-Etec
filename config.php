<?php
declare(strict_types=1);

const HOTEL_NAME = 'Caeli Pars Hotel Fazenda';

// E-mail que receberá as notificações de novas reservas.
const HOTEL_EMAIL = 'emanuellopesproo@gmail.com';
const MAIL_FROM = 'emanuellopesproo@gmail.com';

// Configurações de e-mail via PHPMailer/SMTP.
const ENABLE_EMAILS = true;
const SMTP_HOST = 'smtp.gmail.com';
const SMTP_PORT = 587;
const SMTP_USERNAME = 'emanuellopesproo@gmail.com';
const SMTP_PASSWORD = 'jmfu sera tnad rqox';
const SMTP_SECURE = 'tls';

// Tabela central de produtos e serviços.
require_once __DIR__ . '/precos.php';

// Integração Pix via Mercado Pago.
const MERCADO_PAGO_ACCESS_TOKEN = '';
const MERCADO_PAGO_PAYMENT_METHOD = 'pix';

// Pix manual para projeto pequeno/teste. Preencha sua chave Pix aqui.
// Pode ser CPF, CNPJ, e-mail, telefone com DDI ou chave aleatória.
const MANUAL_PIX_KEY = 'emanuellopesproo@gmail.com';
const MANUAL_PIX_RECEIVER_NAME = 'CAELI PARS';
const MANUAL_PIX_RECEIVER_CITY = 'TAQUARITINGA';
