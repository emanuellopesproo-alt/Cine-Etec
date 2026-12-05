(() => {
  "use strict";
  const $ = (selector) => document.querySelector(selector);
  const $$ = (selector) => [...document.querySelectorAll(selector)];
  const C = window.Caeli;
  const catalog = window.CAELIS_CATALOG;
  if (!C || !catalog) {
    $("#loadingMessage").textContent =
      "Não conseguimos carregar as opções de reserva. Atualize a página para tentar novamente.";
    return;
  }
  const form = $("#bookingForm");
  const fields = form.elements;
  const panels = $$("[data-step]");
  const params = new URLSearchParams(location.search);
  let mode = ["diaria", "pacote", "visita"].includes(params.get("modalidade"))
    ? params.get("modalidade")
    : "diaria";
  let category = ["SPA", "Aventura", "Lazer", "Eventos"].includes(
    params.get("categoria"),
  )
    ? params.get("categoria")
    : mode === "visita"
      ? "Lazer"
      : "Aventura";
  let current = 0;
  let reached = 0;
  let submitting = false;
  let completed = false;
  const quantities = Object.fromEntries(
    catalog.servicos.map((item) => [item.nome, 0]),
  );
  let selectedStay = "";
  const chosen = params.has("estadia") ? Number(params.get("estadia")) : -1;
  if (Number.isInteger(chosen) && catalog.hospedagens[chosen]) {
    selectedStay = catalog.hospedagens[chosen].nome;
    mode = catalog.hospedagens[chosen].noites ? "pacote" : "diaria";
  }
  const state = () => ({
    nome: fields.nome.value.trim(),
    email: fields.email.value.trim(),
    telefone: fields.telefone.value.trim(),
    cpf: fields.cpf.value.trim(),
    tipo: selectedStay,
    hospedes: fields.hospedes.value,
    checkin: C.parseBrDate(fields.checkin.value),
    checkout: C.parseBrDate(fields.checkout.value),
    quantidades: { ...quantities },
    interesses: [],
    observacoes: fields.observacoes.value.trim(),
  });
  function error(message) {
    $("#formError").textContent = message;
    $("#formError").hidden = !message;
  }
  function line(label, value) {
    return `<div class="summary-line"><span>${C.escape(label)}</span><strong>${C.escape(value)}</strong></div>`;
  }
  function renderSummary() {
    const data = state();
    const budget = C.quote(catalog, data);
    const hasPlan = Boolean(selectedStay);
    $("#summaryEmpty").hidden = hasPlan;
    $("#summaryTitle").textContent =
      budget.stay?.nome ||
      (hasPlan ? "Um dia no Caeli Pars." : "Seu plano começa aqui.");
    $("#summaryDetails").innerHTML = hasPlan
      ? line("Pessoas", data.hospedes || "A definir") +
        line("Entrada", C.date(data.checkin)) +
        line("Saída", C.date(data.checkout)) +
        (budget.stay
          ? line(
              "Hospedagem",
              budget.nights > 0 ? C.money(budget.lodging) : "Escolha as datas",
            )
          : "")
      : "";
    $("#summaryServices").hidden = !budget.items.length;
    $("#summaryServices").innerHTML = budget.items
      .map((item) =>
        line(
          `${item.quantity} × ${item.nome}`,
          C.money(item.preco * item.quantity),
        ),
      )
      .join("");
    $("#summaryTotal").textContent =
      hasPlan || budget.items.length ? C.money(budget.total) : "—";
    $("#selectedCount").textContent = String(budget.items.length);
    $("#summaryDisclaimer").textContent = budget.consultation
      ? "Eventos sujeitos à confirmação de estrutura e disponibilidade. Sem cobrança automática."
      : "Valores por acomodação e serviços escolhidos. Sujeito à disponibilidade.";
    $("#reviewTotal").textContent = C.money(budget.total);
    return budget;
  }
  function renderReview() {
    const data = state();
    const budget = renderSummary();
    $("#reviewContact").innerHTML = [data.nome, data.email, data.telefone]
      .map((value) => `<p>${C.escape(value)}</p>`)
      .join("");
    $("#reviewStay").innerHTML =
      `<p><strong>${C.escape(data.tipo)}</strong></p><p>${C.escape(data.hospedes)} pessoa(s) · ${C.date(data.checkin)} a ${C.date(data.checkout)}</p><p>${budget.stay ? `${budget.nights} noite(s) · ${C.money(budget.lodging)} por acomodação` : "Visita sem hospedagem"}</p>`;
    $("#reviewServices").innerHTML = budget.items.length
      ? budget.items
          .map(
            (item) =>
              `<li><span>${item.quantity} × ${C.escape(item.nome)}</span><strong>${C.money(item.preco * item.quantity)}</strong></li>`,
          )
          .join("")
      : "<li>Nenhum serviço adicional selecionado.</li>";
    $("#reviewConditions").textContent = budget.consultation
      ? "A equipe confirma as condições do evento antes de qualquer pagamento. Refeições não estão incluídas."
      : "A equipe confirma a disponibilidade. Refeições não estão incluídas neste orçamento.";
  }
  function adjustDates(force = false) {
    const stay = catalog.hospedagens.find((item) => item.nome === selectedStay);
    const visit = selectedStay === "Sem hospedagem";
    const checkin = C.parseBrDate(fields.checkin.value);
    $("#dateHint").textContent = `Digite dia, mês e ano completo (dd/mm/aaaa). Entrada de ${C.date(C.today())} até ${C.date(C.bookingLimit())}, com no máximo 1 ano de antecedência.`;
    if (checkin && checkin >= C.today() && checkin <= C.bookingLimit() &&
        (force || !fields.checkout.value)) {
      fields.checkout.value = C.date(C.addDays(
        checkin, stay?.noites || (visit ? 0 : 1),
      ));
    }
  }
  function updateCapacity() {
    const stay = catalog.hospedagens.find((item) => item.nome === selectedStay);
    const previous = fields.hospedes.value;
    fields.hospedes.replaceChildren(new Option("Selecione a quantidade", ""));
    for (let n = 1; n <= (stay?.capacidade || 20); n++)
      fields.hospedes.add(
        new Option(`${n} ${n === 1 ? "pessoa" : "pessoas"}`, String(n)),
      );
    fields.hospedes.value = previous;
    const visit = selectedStay === "Sem hospedagem";
    $("#guestLabel").textContent = visit ? "Pessoas na visita" : "Hóspedes";
    $("#capacityHint").textContent = stay
      ? `Esta acomodação recebe até ${stay.capacidade} ${stay.nome.includes("2 adultos") ? "adultos" : "pessoas"}.`
      : "Informe o total de pessoas que visitarão a fazenda.";
    $("#stayHint").textContent = visit
      ? "Entrada e saída podem ser no mesmo dia. Na próxima etapa, escolha pelo menos um serviço."
      : stay?.noites
        ? "Pacote de 5 dias e 4 noites. A saída é sugerida ao escolher a entrada. Valor por acomodação."
        : "O valor da hospedagem é por acomodação, não por pessoa.";
    $("#activitiesHint").textContent = visit
      ? "Para visitar sem hospedagem, selecione pelo menos um serviço, como Day Use."
      : "As experiências são opcionais para quem se hospeda. Você também pode seguir sem adicionar.";
    adjustDates(Boolean(stay?.noites) || visit);
  }
  function renderStays() {
    $$("[data-mode]").forEach((button) =>
      button.setAttribute("aria-pressed", String(button.dataset.mode === mode)),
    );
    const options =
      mode === "visita"
        ? [
            {
              nome: "Sem hospedagem",
              preco: 0,
              descricao:
                "Aproveite o Day Use, o SPA ou outras experiências. Você escolhe os serviços na próxima etapa.",
            },
          ]
        : catalog.hospedagens.filter(
            (item) => Boolean(item.noites) === (mode === "pacote"),
          );
    if (!options.some((item) => item.nome === selectedStay))
      selectedStay = mode === "visita" ? "Sem hospedagem" : "";
    $("#stayOptions").innerHTML = options
      .map(
        (item) =>
          `<label class="option-card"><input type="radio" name="tipo" value="${C.escape(item.nome)}" ${item.nome === selectedStay ? "checked" : ""} required><span class="option-content"><span class="option-title"><span>${C.escape(item.nome.replace("Hospedagem Diária - ", "Quarto · ").replace("Hospedagem Pacote 5 dias - ", "Quarto · "))}</span><strong>${mode === "visita" ? "Você escolhe" : C.money(item.preco)}</strong></span><span class="option-description">${C.escape(item.descricao)} ${mode === "visita" ? "" : mode === "pacote" ? "Preço por pacote." : "Preço por diária."}</span></span></label>`,
      )
      .join("");
    updateCapacity();
    renderSummary();
  }
  function renderServices() {
    $("#serviceOptions").innerHTML = catalog.servicos
      .map(
        (item, index) =>
          `<article class="service-option" data-service-row="${index}" data-group="${item.categoria}"><div><h3 id="serviceLabel${index}">${C.escape(item.nome)}</h3><p>${C.escape(item.descricao)}</p><strong>${C.money(item.preco)} <span class="muted">/ ${item.unidade || "participação ou sessão"}</span></strong></div><div class="quantity"><button type="button" data-delta="-1" data-index="${index}" aria-label="Diminuir quantidade de ${C.escape(item.nome)}">−</button><input type="number" min="0" max="100" step="1" inputmode="numeric" value="${quantities[item.nome]}" data-quantity="${index}" aria-labelledby="serviceLabel${index}"><button type="button" data-delta="1" data-index="${index}" aria-label="Aumentar quantidade de ${C.escape(item.nome)}">+</button></div></article>`,
      )
      .join("");
    filterServices();
  }
  function filterServices() {
    $$("[data-category]").forEach((button) =>
      button.setAttribute(
        "aria-pressed",
        String(button.dataset.category === category),
      ),
    );
    let visible = 0;
    $$("[data-service-row]").forEach((row) => {
      const item = catalog.servicos[Number(row.dataset.serviceRow)];
      const show =
        category === "selecionados"
          ? quantities[item.nome] > 0
          : item.categoria === category;
      row.hidden = !show;
      if (show) visible++;
    });
    $("#emptyServices").hidden = Boolean(visible);
  }
  function showStep(index, focus = true) {
    current = index;
    reached = Math.max(reached, current);
    panels.forEach((panel, i) => {
      panel.hidden = i !== current;
      panel.disabled = i !== current;
    });
    $$("[data-step-link]").forEach((button, i) => {
      button.disabled = i > reached || submitting;
      button.classList.toggle("complete", i < current);
      if (i === current) button.setAttribute("aria-current", "step");
      else button.removeAttribute("aria-current");
    });
    $("#previousButton").hidden = current === 0;
    $("#stepFootnote").hidden = current !== 0;
    $("#nextButton").hidden = current === 3;
    $("#submitButton").hidden = current !== 3;
    error("");
    renderSummary();
    if (current === 3) renderReview();
    if (focus)
      panels[current].querySelector("h2").focus({ preventScroll: false });
  }
  function validateStep(index) {
    if (index === 0) {
      fields.nome.setCustomValidity(
        fields.nome.value.trim().length < 3 ? "Informe seu nome completo." : "",
      );
      fields.telefone.setCustomValidity(
        fields.telefone.value.replace(/\D/g, "").length < 10
          ? "Informe um telefone com DDD."
          : "",
      );
    }
    if (index === 1) {
      for (const field of [fields.checkin, fields.checkout]) {
        if (!C.parseBrDate(field.value)) {
          error("Informe uma data válida no formato dd/mm/aaaa, com o ano completo (4 dígitos).");
          field.focus();
          return false;
        }
      }
      const message = C.stayError(catalog, state());
      if (message) {
        error(message);
        return false;
      }
    }
    if (index === 2) {
      const invalid = $$("[data-quantity]").find(
        (input) =>
          !Number.isInteger(Number(input.value)) ||
          Number(input.value) < 0 ||
          Number(input.value) > 100,
      );
      if (invalid) {
        category = catalog.servicos[Number(invalid.dataset.quantity)].categoria;
        filterServices();
        error("Use quantidades inteiras entre 0 e 100.");
        invalid.focus();
        return false;
      }
      if (
        selectedStay === "Sem hospedagem" &&
        !C.quote(catalog, state()).items.length
      ) {
        error("Escolha pelo menos um serviço para sua visita.");
        return false;
      }
    }
    if (index === 3)
      fields.cpf.setCustomValidity(
        C.validCpf(fields.cpf.value) ? "" : "Informe um CPF válido.",
      );
    const invalid = [
      ...panels[index].querySelectorAll("input,select,textarea"),
    ].find((input) => !input.checkValidity());
    if (invalid) {
      error(invalid.validationMessage || "Confira os campos desta etapa.");
      invalid.reportValidity();
      return false;
    }
    return true;
  }
  function navigate(target) {
    if (submitting || completed) return;
    if (target > current) {
      for (let index = current; index < target; index++) {
        showStep(index, false);
        if (!validateStep(index)) return;
      }
    }
    showStep(target);
  }
  $("#nextButton").addEventListener("click", () =>
    navigate(Math.min(3, current + 1)),
  );
  $("#previousButton").addEventListener("click", () =>
    navigate(Math.max(0, current - 1)),
  );
  $$("[data-step-link]").forEach((button) =>
    button.addEventListener("click", () =>
      navigate(Number(button.dataset.stepLink)),
    ),
  );
  $$("[data-edit]").forEach((button) =>
    button.addEventListener("click", () =>
      navigate(Number(button.dataset.edit)),
    ),
  );
  $$("[data-mode]").forEach((button) =>
    button.addEventListener("click", () => {
      mode = button.dataset.mode;
      error("");
      renderStays();
    }),
  );
  $$("[data-category]").forEach((button) =>
    button.addEventListener("click", () => {
      category = button.dataset.category;
      filterServices();
    }),
  );
  $("#stayOptions").addEventListener("change", (event) => {
    if (event.target.name === "tipo") {
      selectedStay = event.target.value;
      updateCapacity();
      renderSummary();
      error("");
    }
  });
  $("#serviceOptions").addEventListener("click", (event) => {
    const button = event.target.closest("[data-delta]");
    if (!button) return;
    const index = Number(button.dataset.index);
    const item = catalog.servicos[index];
    quantities[item.nome] = Math.max(
      0,
      Math.min(
        100,
        (Number(quantities[item.nome]) || 0) + Number(button.dataset.delta),
      ),
    );
    $(`[data-quantity="${index}"]`).value = quantities[item.nome];
    renderSummary();
    if (category === "selecionados") filterServices();
  });
  form.addEventListener("input", (event) => {
    error("");
    if (event.target.setCustomValidity) event.target.setCustomValidity("");
    if (event.target === fields.checkin || event.target === fields.checkout) {
      const input = event.target;
      const beforeCursor = input.value.slice(0, input.selectionStart).replace(/\D/g, "").length;
      const digits = input.value.replace(/\D/g, "").slice(0, 8);
      const formatted = digits.replace(/(\d{2})(\d)/, "$1/$2").replace(/(\d{2}\/\d{2})(\d)/, "$1/$2");
      if (input.value !== formatted) {
        input.value = formatted;
        const cursor = beforeCursor + (beforeCursor > 2 ? 1 : 0) + (beforeCursor > 4 ? 1 : 0);
        input.setSelectionRange(cursor, cursor);
      }
    }
    if (event.target.hasAttribute("data-quantity")) {
      const index = Number(event.target.dataset.quantity);
      quantities[catalog.servicos[index].nome] = Number(event.target.value);
    }
    if (event.target === fields.cpf) {
      const digits = fields.cpf.value.replace(/\D/g, "").slice(0, 11);
      fields.cpf.value = digits
        .replace(/(\d{3})(\d)/, "$1.$2")
        .replace(/(\d{3})(\d)/, "$1.$2")
        .replace(/(\d{3})(\d{1,2})$/, "$1-$2");
    }
    renderSummary();
  });
  fields.checkin.addEventListener("change", () => {
    adjustDates();
    renderSummary();
  });
  function setBusy(value) {
    submitting = value;
    $("#submitButton").disabled = value;
    $("#submitButton").textContent = value
      ? "Enviando solicitação…"
      : "Enviar solicitação ↗";
    $("#previousButton").disabled = value;
    $$("[data-edit],[data-step-link]").forEach(
      (button) =>
        (button.disabled =
          value ||
          (button.hasAttribute("data-step-link") &&
            Number(button.dataset.stepLink) > reached)),
    );
    form.setAttribute("aria-busy", String(value));
  }
  function success(result, payload) {
    completed = true;
    form.hidden = true;
    $("#successPanel").hidden = false;
    $$("[data-step-link]").forEach((button) => {
      button.disabled = true;
      button.classList.add("complete");
      button.removeAttribute("aria-current");
    });
    const total = Number(result.reserva.valor_total);
    $("#summaryTotal").textContent = C.money(total);
    $("#reservationCode").textContent = result.reserva.id;
    $("#successMessage").textContent =
      `${payload.nome}, recebemos sua solicitação para ${C.date(payload.checkin)}. Nossa equipe entrará em contato para confirmar a disponibilidade e os próximos passos. Total estimado: ${C.money(total)}.`;
    const selected =
      C.quote(catalog, payload)
        .items.map((item) => `${item.quantity} × ${item.nome}`)
        .join(", ") || "Nenhuma";
    $("#bookingWhatsapp").href = C.whatsapp(
      `Olá! Enviei uma solicitação no Caeli Pars.\nReserva: ${result.reserva.id}\nNome: ${payload.nome}\nEstadia: ${payload.tipo}\nDatas: ${C.date(payload.checkin)} a ${C.date(payload.checkout)}\nPessoas: ${payload.hospedes}\nExperiências: ${selected}\nTotal estimado: ${C.money(total)}`,
    );
    const payment = result.payment;
    $("#pixPanel").hidden = !payment;
    if (payment) {
      $("#paymentMessage").textContent = payment.created
        ? "Seu Pix está disponível abaixo. A confirmação de disponibilidade é feita pela equipe."
        : "Nossa equipe orientará você sobre o pagamento após conferir as condições da solicitação.";
      if (payment.qr_code_base64) {
        $("#pixQr").src = `data:image/png;base64,${payment.qr_code_base64}`;
        $("#pixQr").hidden = false;
      }
      if (payment.qr_code) {
        $("#pixCode").value = payment.qr_code;
        $("#pixCodeField").hidden = false;
        $("#copyPix").hidden = false;
      }
      if (payment.ticket_url) {
        try {
          const url = new URL(payment.ticket_url);
          if (url.protocol === "https:") {
            $("#paymentLink").href = url.href;
            $("#paymentLink").hidden = false;
          }
        } catch {
          /* Invalid provider link: keep the Pix code available. */
        }
      }
    }
    $("#successTitle").focus();
  }
  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (submitting || completed) return;
    if (current < 3) {
      navigate(current + 1);
      return;
    }
    for (let index = 0; index < 4; index++) {
      showStep(index, false);
      if (!validateStep(index)) {
        panels[index].querySelector("h2").focus();
        return;
      }
    }
    const payload = state();
    setBusy(true);
    try {
      success(await C.post(form.action, payload), payload);
    } catch (err) {
      error(
        err.message ||
          "Não foi possível enviar. Verifique sua conexão e tente novamente.",
      );
    } finally {
      setBusy(false);
      if (completed)
        $$("[data-step-link]").forEach((button) => (button.disabled = true));
    }
  });
  $("#copyPix").addEventListener("click", async () => {
    try {
      await navigator.clipboard.writeText($("#pixCode").value);
      $("#copyMessage").textContent = "Código Pix copiado.";
    } catch {
      $("#pixCode").focus();
      $("#pixCode").select();
      $("#copyMessage").textContent =
        "Selecione e copie o código no campo acima.";
    }
  });
  renderStays();
  renderServices();
  showStep(0, false);
  $("#loadingMessage").hidden = true;
  $("#bookingContent").hidden = false;
})();
