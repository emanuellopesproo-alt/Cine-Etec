(function (root) {
  "use strict";
  const money = (value) =>
    new Intl.NumberFormat("pt-BR", {
      style: "currency",
      currency: "BRL",
    }).format(value);
  const escape = (value) =>
    String(value).replace(
      /[&<>"']/g,
      (char) =>
        ({
          "&": "&amp;",
          "<": "&lt;",
          ">": "&gt;",
          '"': "&quot;",
          "'": "&#39;",
        })[char],
    );
  const date = (value) =>
    value
      ? new Intl.DateTimeFormat("pt-BR", { timeZone: "UTC" }).format(
          new Date(value + "T12:00:00Z"),
        )
      : "A definir";
  function today() {
    const parts = new Intl.DateTimeFormat("en", {
      timeZone: "America/Sao_Paulo",
      year: "numeric",
      month: "2-digit",
      day: "2-digit",
    }).formatToParts(new Date());
    const p = Object.fromEntries(parts.map((part) => [part.type, part.value]));
    return `${p.year}-${p.month}-${p.day}`;
  }
  function addDays(value, days) {
    if (!value) return "";
    const result = new Date(value + "T12:00:00Z");
    result.setUTCDate(result.getUTCDate() + days);
    return result.toISOString().slice(0, 10);
  }
  function validDate(value) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
    const parsed = new Date(value + "T12:00:00Z");
    return Number.isFinite(parsed.getTime()) &&
      parsed.toISOString().slice(0, 10) === value;
  }
  function parseBrDate(value) {
    const match = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(value.trim());
    if (!match) return "";
    const iso = `${match[3]}-${match[2]}-${match[1]}`;
    return validDate(iso) ? iso : "";
  }
  function bookingLimit(value = today()) {
    const [year, month, day] = value.split("-").map(Number);
    const lastDay = new Date(Date.UTC(year + 1, month, 0)).getUTCDate();
    return `${year + 1}-${String(month).padStart(2, "0")}-${String(Math.min(day, lastDay)).padStart(2, "0")}`;
  }
  function nights(start, end) {
    if (!start || !end) return 0;
    return Math.round(
      (new Date(end + "T12:00:00Z") - new Date(start + "T12:00:00Z")) /
        86400000,
    );
  }
  function quote(catalog, data) {
    const stay = catalog.hospedagens.find((item) => item.nome === data.tipo);
    const count = nights(data.checkin, data.checkout);
    const lodging = stay
      ? Math.round(stay.preco * 100) * (stay.noites ? 1 : Math.max(0, count))
      : 0;
    const items = catalog.servicos
      .map((item) => ({
        ...item,
        quantity: Number(data.quantidades?.[item.nome] || 0),
      }))
      .filter((item) => Number.isInteger(item.quantity) && item.quantity > 0);
    const services = items.reduce(
      (total, item) => total + Math.round(item.preco * 100) * item.quantity,
      0,
    );
    return {
      stay,
      nights: count,
      items,
      lodging: lodging / 100,
      services: services / 100,
      total: (lodging + services) / 100,
      consultation: items.some((item) => item.categoria === "Eventos"),
    };
  }
  function stayError(catalog, data, minDate = today()) {
    const stay = catalog.hospedagens.find((item) => item.nome === data.tipo);
    const visit = data.tipo === "Sem hospedagem";
    if (!stay && !visit) return "Escolha uma acomodação para continuar.";
    const people = Number(data.hospedes);
    if (
      !Number.isInteger(people) ||
      people < 1 ||
      people > (stay?.capacidade || 20)
    )
      return `Selecione de 1 a ${stay?.capacidade || 20} pessoas para esta opção.`;
    if (!data.checkin || !data.checkout)
      return "Informe as datas de entrada e saída.";
    if (!validDate(data.checkin) || !validDate(data.checkout))
      return "Informe datas válidas, com o ano completo.";
    const count = nights(data.checkin, data.checkout);
    if (!Number.isFinite(count) || data.checkin < minDate)
      return "Escolha uma entrada a partir de hoje.";
    if (data.checkin > bookingLimit(minDate))
      return `A entrada pode ser reservada com até 1 ano de antecedência, até ${date(bookingLimit(minDate))}.`;
    if (count < (visit ? 0 : 1))
      return visit
        ? "A saída não pode ser anterior à entrada."
        : "A saída deve ser posterior à entrada.";
    if (stay?.noites && count !== stay.noites)
      return "O pacote de 5 dias inclui exatamente 4 noites. Ajuste as datas.";
    return "";
  }
  function restaurantQuote(catalog, service, people) {
    const item = catalog.restaurante.find((item) => item.valor === service);
    return {
      item,
      total:
        item?.unidade === "pessoa"
          ? (Math.round(item.preco * 100) * Number(people || 0)) / 100
          : null,
    };
  }
  function validCpf(value) {
    const cpf = String(value).replace(/\D/g, "");
    if (cpf.length !== 11 || /^(\d)\1{10}$/.test(cpf)) return false;
    for (let digit = 9; digit < 11; digit++) {
      let sum = 0;
      for (let i = 0; i < digit; i++) sum += Number(cpf[i]) * (digit + 1 - i);
      if (((sum * 10) % 11) % 10 !== Number(cpf[digit])) return false;
    }
    return true;
  }
  function whatsapp(text) {
    const phone = String(root.CAELIS_CONFIG?.whatsapp || "").replace(/\D/g, "");
    return `https://wa.me/${phone}?text=${encodeURIComponent(text)}`;
  }
  async function post(url, payload) {
    const response = await fetch(url, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
      },
      body: JSON.stringify(payload),
    });
    const result = await response.json().catch(() => {
      throw new Error(
        "Não foi possível confirmar o envio. Confira com a equipe antes de tentar novamente.",
      );
    });
    if (!response.ok || !result.ok)
      throw new Error(
        result.message ||
          "Não foi possível registrar sua solicitação. Tente novamente.",
      );
    return result;
  }
  const api = {
    money,
    escape,
    date,
    today,
    addDays,
    validDate,
    parseBrDate,
    bookingLimit,
    nights,
    quote,
    stayError,
    restaurantQuote,
    validCpf,
    whatsapp,
    post,
  };
  root.Caeli = api;
  if (typeof module !== "undefined" && module.exports) module.exports = api;
})(typeof window !== "undefined" ? window : globalThis);
