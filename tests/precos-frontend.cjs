const fs = require("node:fs");
const path = require("node:path");
const assert = require("node:assert/strict");
const C = require("../assets/caeli-core.js");
const catalog = JSON.parse(
  fs.readFileSync(path.join(__dirname, "../catalogo.json"), "utf8"),
);
const stayError = (catalog, data) => C.stayError(catalog, data, "2030-01-01");
const stay = (i, people, start, end, quantidades = {}) => ({
  tipo: i === null ? "Sem hospedagem" : catalog.hospedagens[i].nome,
  hospedes: people,
  checkin: start,
  checkout: end,
  quantidades,
});
assert.equal(
  C.quote(
    catalog,
    stay(0, 2, "2030-01-01", "2030-01-03", { Tirolesa: 2, "Day Spa": 1 }),
  ).total,
  2045,
);
assert.equal(
  C.quote(catalog, stay(2, 2, "2030-01-01", "2030-01-03")).total,
  1900,
);
for (const [i, total] of [
  [3, 3000],
  [4, 6500],
  [5, 4500],
]) {
  assert.equal(
    C.quote(catalog, stay(i, 2, "2030-01-01", "2030-01-05")).total,
    total,
  );
  assert.equal(
    stayError(catalog, stay(i, 2, "2030-01-01", "2030-01-05")),
    "",
  );
  assert.notEqual(
    stayError(catalog, stay(i, 2, "2030-01-01", "2030-01-06")),
    "",
  );
}
assert.notEqual(
  stayError(catalog, stay(2, 3, "2030-01-01", "2030-01-03")),
  "",
);
assert.notEqual(
  stayError(catalog, stay(0, 2, "2030-01-01", "2030-01-01")),
  "",
);
assert.equal(
  stayError(catalog, stay(null, 2, "2030-01-01", "2030-01-01")),
  "",
);
assert.equal(
  C.quote(catalog, stay(null, 2, "2030-01-01", "2030-01-01", { "Day Use": 2 }))
    .total,
  240,
);
assert.equal(C.restaurantQuote(catalog, "Café da manhã", 3).total, 149.7);
assert.equal(C.restaurantQuote(catalog, "Almoço", 3).total, null);
assert.equal(C.restaurantQuote(catalog, "Jantar", 3).total, null);
assert.equal(C.addDays("2030-01-29", 4), "2030-02-02");
assert.equal(C.parseBrDate("09/02/2030"), "2030-02-09");
assert.equal(C.parseBrDate("29/02/2028"), "2028-02-29");
for (const invalid of ["09/02/30", "31/04/2030", "29/02/2030", "00/01/2030", "01/13/2030", "2030-01-01", "01/01/", ""]) {
  assert.equal(C.parseBrDate(invalid), "", invalid);
}
assert.equal(C.bookingLimit("2028-02-29"), "2029-02-28");
assert.equal(C.bookingLimit("2027-03-01"), "2028-03-01");
assert.equal(stayError(catalog, stay(0, 2, "2031-01-01", "2031-01-02")), "");
assert.match(stayError(catalog, stay(0, 2, "2031-01-02", "2031-01-03")), /1 ano/);
assert.match(stayError(catalog, stay(0, 2, "2029-12-31", "2030-01-02")), /hoje/);
assert.match(stayError(catalog, stay(0, 2, "2030-02-30", "2030-03-02")), /válidas/);
assert.equal(C.validCpf("000.000.000-00"), false);
assert.equal(C.validCpf("529.982.247-25"), true);
assert.equal(C.escape("<script>"), "&lt;script&gt;");
console.log("OK: preços, datas, pacotes, capacidades, restaurante e CPF.");
