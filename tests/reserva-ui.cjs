// Run with jsdom available in NODE_PATH. Requests are mocked; no bookings or emails are sent.
const { JSDOM, VirtualConsole } = require("jsdom");
const fs = require("node:fs");
const path = require("node:path");
const assert = require("node:assert/strict");
const root = path.join(__dirname, "..");
const catalog = JSON.parse(
  fs.readFileSync(path.join(root, "catalogo.json"), "utf8"),
);
function setup(file, query = "") {
  const errors = [];
  const virtualConsole = new VirtualConsole();
  virtualConsole.on("jsdomError", (error) => errors.push(error));
  const dom = new JSDOM(fs.readFileSync(path.join(root, file), "utf8"), {
    url: "http://localhost/" + file + query,
    runScripts: "outside-only",
    virtualConsole,
  });
  const w = dom.window;
  const RealDate = w.Date;
  w.Date = class extends RealDate {
    constructor(...args) {
      super(...(args.length ? args : ["2030-01-01T12:00:00Z"]));
    }
    static now() { return new RealDate("2030-01-01T12:00:00Z").getTime(); }
  };
  w.CAELIS_CATALOG = catalog;
  w.CAELIS_CONFIG = { whatsapp: "" };
  let calls = [];
  w.fetch = async (url, options) => {
    const payload = JSON.parse(options.body);
    calls.push(payload);
    return {
      ok: true,
      json: async () => ({
        ok: true,
        reserva: {
          id: "TESTE-SEM-GRAVACAO",
          valor_total:
            file === "index.html"
              ? null
              : w.Caeli.quote(catalog, payload).total,
        },
        payment: { created: false },
      }),
    };
  };
  w.eval(fs.readFileSync(path.join(root, "assets/caeli-core.js"), "utf8"));
  w.eval(
    fs.readFileSync(
      path.join(
        root,
        file === "index.html" ? "assets/home.js" : "assets/hospedagem.js",
      ),
      "utf8",
    ),
  );
  const $ = (selector) => w.document.querySelector(selector);
  const input = (name, value) => {
    const el = $(`[name="${name}"]`);
    el.value = value;
    el.dispatchEvent(new w.Event("input", { bubbles: true }));
  };
  const click = (selector) => $(selector).click();
  const change = (name) =>
    $(`[name="${name}"]`).dispatchEvent(
      new w.Event("change", { bubbles: true }),
    );
  const submit = () =>
    $("#bookingForm").dispatchEvent(
      new w.Event("submit", { bubbles: true, cancelable: true }),
    );
  return {
    w,
    $,
    input,
    click,
    change,
    submit,
    calls,
    errors,
    close: () => w.close(),
  };
}
const tick = () => new Promise((resolve) => setTimeout(resolve, 0));
function contact(t) {
  t.input("nome", "Pessoa de Teste");
  t.input("email", "teste@example.invalid");
  t.input("telefone", "11999999999");
  t.click("#nextButton");
}
async function main() {
  const dates = setup("hospedagem.html", "?estadia=0");
  contact(dates);
  dates.input("hospedes", "2");
  for (const value of ["01/01/30", "31/04/2030", "29/02/2030", "31/12/2029", "02/01/2031"]) {
    dates.input("checkin", value);
    dates.input("checkout", "03/01/2031");
    dates.click("#nextButton");
    assert.equal(dates.$('[data-step="1"]').hidden, false, `Data rejeitada: ${value}`);
    assert.equal(dates.$("#formError").hidden, false);
  }
  dates.input("checkin", "01012031");
  assert.equal(dates.$('[name="checkin"]').value, "01/01/2031");
  dates.change("checkin");
  assert.equal(dates.$('[name="checkout"]').value, "03/01/2031", "Preserva a saída escolhida");
  dates.click("#nextButton");
  assert.equal(dates.$('[data-step="2"]').hidden, false, "Aceita entrada no limite de um ano");
  assert.equal(dates.errors.length, 0, "Digitação parcial não causa erro no resumo");
  dates.close();
  const t = setup("hospedagem.html", "?estadia=0");
  assert.equal(t.$("#bookingContent").hidden, false);
  t.click("#nextButton");
  assert.equal(
    t.$('[data-step="0"]').hidden,
    false,
    "Campos vazios bloqueiam avanço",
  );
  contact(t);
  assert.equal(t.$('[data-step="1"]').hidden, false);
  t.input("hospedes", "2");
  t.input("checkin", "01/01/2030");
  t.change("checkin");
  t.input("checkout", "03/01/2030");
  t.click("#nextButton");
  assert.equal(t.$('[data-step="2"]').hidden, false);
  t.click('[data-delta="1"][data-index="12"]');
  t.click('[data-delta="1"][data-index="12"]');
  t.click('[data-category="SPA"]');
  t.click('[data-delta="1"][data-index="0"]');
  t.click("#nextButton");
  assert.equal(t.$('[data-step="3"]').hidden, false);
  assert.match(t.$("#reviewContact").textContent, /Pessoa de Teste/);
  assert.match(t.$("#reviewTotal").textContent, /2\.045,00/);
  t.click('[data-edit="0"]');
  assert.equal(t.$('[name="nome"]').value, "Pessoa de Teste");
  t.click('[data-step-link="3"]');
  assert.equal(
    t.$('[data-step="3"]').hidden,
    false,
    "Volta à revisão preserva dados",
  );
  t.input("cpf", "00000000000");
  t.submit();
  assert.equal(t.calls.length, 0, "CPF inválido não envia");
  t.input("cpf", "52998224725");
  t.submit();
  t.submit();
  await tick();
  assert.equal(t.calls.length, 1, "Bloqueia envios duplicados");
  assert.equal(
    t.calls[0].nome,
    "Pessoa de Teste",
    "Campos das etapas desabilitadas preservados no payload",
  );
  assert.equal(t.calls[0].quantidades.Tirolesa, 2);
  assert.equal(t.calls[0].checkin, "2030-01-01", "Envia a data no formato do servidor");
  assert.equal(t.calls[0].checkout, "2030-01-03");
  assert.equal(t.$("#successPanel").hidden, false);
  assert.match(t.$("#bookingWhatsapp").href, /TESTE-SEM-GRAVACAO/);
  assert.equal(t.errors.length, 0);
  t.close();
  const p = setup("hospedagem.html", "?modalidade=pacote");
  contact(p);
  p.click('input[name="tipo"]');
  p.input("hospedes", "2");
  p.input("checkin", "29/01/2030");
  p.change("checkin");
  assert.equal(p.$('[name="checkout"]').value, "02/02/2030");
  p.input("checkout", "03/02/2030");
  p.click("#nextButton");
  assert.equal(p.$('[data-step="1"]').hidden, false);
  p.input("checkout", "02/02/2030");
  p.click("#nextButton");
  assert.equal(p.$('[data-step="2"]').hidden, false);
  p.close();
  const v = setup("hospedagem.html", "?modalidade=visita");
  contact(v);
  v.input("hospedes", "2");
  v.input("checkin", "01/01/2030");
  v.change("checkin");
  assert.equal(v.$('[name="checkout"]').value, "01/01/2030");
  v.click("#nextButton");
  v.click("#nextButton");
  assert.equal(
    v.$('[data-step="2"]').hidden,
    false,
    "Visita sem serviço bloqueada",
  );
  v.click('[data-delta="1"][data-index="10"]');
  v.click("#nextButton");
  assert.equal(v.$('[data-step="3"]').hidden, false);
  v.close();
  const failure = setup("hospedagem.html");
  contact(failure);
  failure.click('input[name="tipo"]');
  failure.input("hospedes", "2");
  failure.input("checkin", "01/01/2030");
  failure.change("checkin");
  failure.click("#nextButton");
  failure.click("#nextButton");
  failure.input("cpf", "52998224725");
  failure.w.fetch = async () => {
    throw new Error("Falha de rede simulada");
  };
  failure.submit();
  await tick();
  assert.equal(failure.$("#submitButton").disabled, false);
  assert.equal(failure.$("#formError").hidden, false);
  assert.equal(failure.$('[name="email"]').value, "teste@example.invalid");
  failure.close();
  const home = setup("index.html");
  assert.equal(home.w.document.querySelectorAll(".stay-card").length, 3);
  assert.equal(home.w.document.querySelectorAll(".catalog-row").length, 25);
  home.input("servico", "Almoço");
  home.input("pessoas_qtd", "3");
  assert.match(home.$("#restaurantTotal").textContent, /A apurar/);
  home.input("servico", "Café da manhã");
  assert.match(home.$("#restaurantTotal").textContent, /149,70/);
  home.input("servico", "Almoço");
  home.input("nome", "Teste Mesa");
  home.input("telefone", "11999999999");
  home.input("data_reserva", "2030-01-01");
  home
    .$("#restaurantForm")
    .dispatchEvent(
      new home.w.Event("submit", { bubbles: true, cancelable: true }),
    );
  await tick();
  assert.equal(home.calls.length, 1);
  assert.equal(home.calls[0].servico, "Almoço");
  assert.match(home.$("#restaurantMessage").textContent, /A apurar/);
  assert.equal(home.errors.length, 0);
  home.close();
  console.log(
    "OK: 4 etapas, validação, edição, orçamento, pacotes, Day Use, envio único, falha de rede, resumo e restaurante. Nenhuma reserva real criada.",
  );
}
main().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
