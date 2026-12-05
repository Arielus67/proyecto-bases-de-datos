// Pruebas del reparto de una cuenta: node tests/js/dividir-cuenta.test.js
'use strict';
const assert = require('assert');
const path = require('path');
const D = require(path.join(__dirname, '../../public/js/sistema/dividir-cuenta.js'));
const suma = a => Math.round(a.reduce((s, n) => s + n, 0) * 100) / 100;

// Partes iguales: suman exacto aunque no divida parejo
const iguales = D.calcular({ total: 100, subtotal: 80, unidades: [], asignaciones: [], personas: 3, modo: 'iguales' });
assert.strictEqual(suma(iguales), 100);
assert.deepStrictEqual(iguales.slice().sort(), [33.33, 33.33, 33.34].sort());

// Por productos: total 11 300 (subtotal 10 000 + 13 % IVA) → factor 1,13
const unidades = D.unidadesDe([{ nombre: 'Casado', cantidad: 2, precio: 4000 }, { nombre: 'Café', cantidad: 1, precio: 2000 }]);
assert.strictEqual(unidades.length, 3);
assert.strictEqual(unidades[0].nombre, 'Casado (1 de 2)');
const partes = D.calcular({ total: 11300, subtotal: 10000, unidades, asignaciones: [0, 1, null], personas: 2, modo: 'productos' });
assert.deepStrictEqual(partes, [5650, 5650]); // 4000 + 1000 compartido = 5000 × 1,13
const partes2 = D.calcular({ total: 11300, subtotal: 10000, unidades, asignaciones: [0, 0, 1], personas: 2, modo: 'productos' });
assert.deepStrictEqual(partes2, [9040, 2260]);

// Redondeo con descuento raro: siempre cuadra al céntimo
const raro = D.calcular({ total: 9999.99, subtotal: 7777, unidades: D.unidadesDe([{ nombre: 'A', cantidad: 7, precio: 1111 }]), asignaciones: [0, 1, 2, null, null, 1, 0], personas: 3, modo: 'productos' });
assert.strictEqual(suma(raro), 9999.99);

// Muchas unidades de un producto se asignan como una sola línea
assert.strictEqual(D.unidadesDe([{ nombre: 'Tortilla', cantidad: 40, precio: 100 }]).length, 1);

console.log('dividir-cuenta: ok');
