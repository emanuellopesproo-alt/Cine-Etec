(() => {
  "use strict";
  const $ = (selector) => document.querySelector(selector);
  const C = window.Caeli;
  const catalog = window.CAELIS_CATALOG;
  const menu = $(".menu-toggle");
  function closeMenu() {
    $("#navLinks").classList.remove("is-open");
    menu.setAttribute("aria-expanded", "false");
  }
  menu.addEventListener("click", () => {
    const open = $("#navLinks").classList.toggle("is-open");
    menu.setAttribute("aria-expanded", String(open));
  });
  $("#navLinks").addEventListener("click", (event) => {
    if (event.target.closest("a")) closeMenu();
  });
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape") closeMenu();
  });
  $("[data-year]").textContent = new Date().getFullYear();
  if (!catalog || !C) {
    $("#stayCards").innerHTML =
      "<p>Não conseguimos carregar os valores. Atualize a página para tentar novamente.</p>";
    $("#fullCatalog").textContent =
      "Tabela indisponível no momento. Atualize a página.";
    $("[data-open-restaurant]").disabled = true;
    return;
  }
  const photos = [
    "photo-1505693416388-ac5ce068fe85",
    "photo-1566665797739-1674de7a421a",
    "photo-1449158743715-0a90ebb6d2d8",
  ];
  const titles = ["Descanso a dois", "Dias em família", "Chalé Luxo"];
  $("#stayCards").innerHTML = catalog.hospedagens
    .slice(0, 3)
    .map(
      (item, index) =>
        `<article class="stay-card"><div class="stay-photo"><img src="https://images.unsplash.com/${photos[index]}?auto=format&fit=crop&w=750&q=80" alt="${C.escape(titles[index])}" loading="lazy"><span class="photo-label">${index === 2 ? "Para um casal" : `Até ${item.capacidade} ${index === 0 ? "adultos" : "pessoas"}`}</span></div><div class="stay-copy"><h3>${titles[index]}</h3><p>${C.escape(item.descricao)}</p><div class="card-price"><div><strong>${C.money(item.preco)}</strong><small>por acomodação / diária</small></div><a class="circle-link" href="hospedagem.html?estadia=${index}" aria-label="Reservar ${titles[index]}">↗</a></div></div></article>`,
    )
    .join("");
  const groups = [
    ["Hospedagem", catalog.hospedagens],
    ...["Aventura", "SPA", "Lazer", "Eventos"].map((group) => [
      group,
      catalog.servicos.filter((item) => item.categoria === group),
    ]),
  ];
  $("#fullCatalog").innerHTML = groups
    .map(
      ([name, items]) =>
        `<section><h3>${name}</h3>${items.map((item) => `<div class="catalog-row"><span>${C.escape(item.nome)}<small>${C.escape(item.unidade || "por participação ou sessão")}</small></span><strong>${C.money(item.preco)}</strong></div>`).join("")}</section>`,
    )
    .join("");
  $("#mealList").innerHTML = catalog.restaurante
    .map(
      (item) =>
        `<div class="meal-row"><div><strong>${C.escape(item.nome)}</strong><small>${C.escape(item.descricao)}</small></div><span>${C.money(item.preco)}<small>por ${item.unidade === "kg" ? "quilo" : "pessoa"}</small></span></div>`,
    )
    .join("");
  const dialog = $("#restaurantDialog");
  const form = $("#restaurantForm");
  const fields = form.elements;
  const submit = form.querySelector("[type=submit]");
  let submitted = false;
  for (let n = 1; n <= 20; n++)
    fields.pessoas_qtd.add(
      new Option(`${n} ${n === 1 ? "pessoa" : "pessoas"}`, String(n)),
    );
  catalog.restaurante.forEach((item) =>
    fields.servico.add(
      new Option(
        `${item.nome} · ${C.money(item.preco)}/${item.unidade}`,
        item.valor,
      ),
    ),
  );
  fields.data_reserva.min = C.today();
  function preview() {
    const budget = C.restaurantQuote(
      catalog,
      fields.servico.value,
      fields.pessoas_qtd.value,
    );
    $("#restaurantRate").textContent = budget.item
      ? `${C.money(budget.item.preco)}/${budget.item.unidade}`
      : "Escolha uma refeição";
    $("#restaurantTotal").textContent = !budget.item
      ? "—"
      : budget.total === null
        ? "A apurar pelo consumo"
        : C.money(budget.total);
  }
  function openRestaurant() {
    if (submitted) {
      form.reset();
      submit.disabled = false;
      submit.textContent = "Solicitar mesa ↗";
      submitted = false;
      $("#restaurantMessage").textContent = "";
      $("#restaurantWhatsapp").hidden = true;
      preview();
    }
    dialog.showModal();
  }
  $("[data-open-restaurant]").addEventListener("click", openRestaurant);
  if (new URLSearchParams(window.location.search).get("mesa") === "1") {
    openRestaurant();
  }
  $("[data-close-restaurant]").addEventListener("click", () => dialog.close());
  form.addEventListener("input", preview);
  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (submit.disabled || !form.reportValidity()) return;
    const payload = Object.fromEntries(new FormData(form));
    submit.disabled = true;
    submit.textContent = "Enviando solicitação…";
    const message = $("#restaurantMessage");
    message.textContent = "";
    message.classList.remove("error");
    try {
      const result = await C.post(form.action, payload);
      const total =
        result.reserva.valor_total === null
          ? "A apurar pelo consumo"
          : C.money(result.reserva.valor_total);
      message.textContent = `Solicitação ${result.reserva.id} recebida para ${C.date(payload.data_reserva)}. Total: ${total}. Nossa equipe confirmará a disponibilidade.`;
      $("#restaurantWhatsapp").href = C.whatsapp(
        `Olá! Enviei uma solicitação de mesa no Caeli Pars.\nReserva: ${result.reserva.id}\nNome: ${payload.nome}\nData: ${C.date(payload.data_reserva)}\nServiço: ${payload.servico}\nPessoas: ${payload.pessoas_qtd}\nTotal: ${total}`,
      );
      $("#restaurantWhatsapp").hidden = false;
      submitted = true;
    } catch (error) {
      message.textContent =
        error.message ||
        "Não foi possível enviar. Verifique sua conexão e tente novamente.";
      message.classList.add("error");
    } finally {
      submit.disabled = submitted;
      submit.textContent = submitted
        ? "Solicitação enviada ✓"
        : "Solicitar mesa ↗";
    }
  });
})();
