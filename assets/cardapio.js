(() => {
  "use strict";
  document.querySelector("[data-year]").textContent = new Date().getFullYear();
  const rates = document.querySelector("#menuRates");
  const C = window.Caeli;
  const catalog = window.CAELIS_CATALOG;
  if (!C || !catalog) {
    rates.textContent =
      "Não foi possível carregar as tarifas. Consulte a equipe para confirmar os valores.";
    return;
  }
  rates.innerHTML = catalog.restaurante
    .map(
      (item) =>
        `<div class="menu-rate"><span>${C.escape(item.nome)}</span><strong>${C.money(item.preco)}</strong><small>por ${item.unidade === "kg" ? "quilo · total conforme consumo" : "pessoa · buffet"}</small></div>`,
    )
    .join("");
})();
