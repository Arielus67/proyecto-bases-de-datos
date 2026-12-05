// Pruebas del codificador ESC/POS (sin impresora): node tests/js/impresora-termica.test.js
'use strict';
const assert = require('assert');
const path = require('path');

const memoria = {};
globalThis.localStorage = { getItem: k => (k in memoria ? memoria[k] : null), setItem: (k, v) => { memoria[k] = String(v); } };
require(path.join(__dirname, '../../public/js/sistema/impresora-termica.js'));
const I = globalThis.ImpresoraTermica;

// Sin impresora elegida se usa el diálogo del sistema
assert.strictEqual(I.configuracion().tipo, 'sistema');
assert.strictEqual(I.configurada(), false);
I.imprimir({}).then(r => assert.strictEqual(r, false));

// Acentos en la página de códigos 850; ₡ se imprime como ¢
assert.deepStrictEqual(I._bytesDeTexto('ñÑáéíóú¿¡'), [0xA4, 0xA5, 0xA0, 0x82, 0xA1, 0xA2, 0xA3, 0xA8, 0xAD]);
assert.deepStrictEqual(I._bytesDeTexto('₡1\u00A0000'), [0xBD, 0x31, 0x20, 0x30, 0x30, 0x30]);
assert.deepStrictEqual(I._bytesDeTexto('ő€'), [0x6F, 0x3F]); // sin equivalente: sin tilde, o «?»
assert.strictEqual(I.monto(1234567.5), '¢1 234 567,50');
assert.strictEqual(I.monto(-150), '-¢150,00');

// Partir sin cortar palabras
assert.deepStrictEqual(I._partir('uno dos tres cuatro', 8), ['uno dos', 'tres', 'cuatro']);
assert.deepStrictEqual(I._partir('abcdefghij', 4), ['abcd', 'efgh', 'ij']);

const datos = {
    encabezado: [{ texto: 'LA COCINA', negrita: true, grande: true }, { texto: 'Cédula 3-101-123456' }],
    items: [{ cantidad: 2, nombre: 'GALLO PINTO CON HUEVO Y NATILLA EXTRA', unitario: 3200, nota: 'sin cebolla' }, { cantidad: 1, nombre: 'CAFÉ', unitario: 1200 }],
    totales: [['Subtotal', 7600], ['Descuento', -0], ['IVA (13%)', 988]],
    total: ['TOTAL PAGADO', 8588],
    datos: [['Comprobante', 'F-000123'], ['Pagado con', 'Efectivo · ¢10 000,00']],
    codigo: 'F-000123',
    clave: '50601122600310112345600100001010000000123199999999',
    pie: ['¡Gracias!'],
};

function lineasDeTexto(bytes) {
    // Quita comandos conocidos y devuelve las líneas impresas
    const salida = [];
    let linea = '';
    for (let i = 0; i < bytes.length; i++) {
        const b = bytes[i];
        if (b === 0x1B) { i += ({ 0x40: 1, 0x74: 2, 0x61: 2, 0x45: 2, 0x70: 4 })[bytes[i + 1]] || 1; continue; }
        if (b === 0x1D) {
            const c = bytes[i + 1];
            if (c === 0x6B) { i += 3 + bytes[i + 3]; continue; }
            i += ({ 0x21: 2, 0x68: 2, 0x77: 2, 0x48: 2, 0x56: 3 })[c] || 1; continue;
        }
        if (b === 0x0A) { salida.push(linea); linea = ''; continue; }
        linea += b >= 0x80 ? '#' : String.fromCharCode(b);
    }
    return salida;
}

for (const ancho of [58, 80]) {
    const columnas = ancho === 58 ? 32 : 48;
    const bytes = I.construirTicket(datos, { ancho, cajon: true });
    assert.ok(bytes instanceof Uint8Array);
    assert.deepStrictEqual(Array.from(bytes.slice(0, 5)), [0x1B, 0x40, 0x1B, 0x74, 2], 'inicializa y elige CP850');
    assert.deepStrictEqual(Array.from(bytes.slice(-4)), [0x1D, 0x56, 0x42, 0x00], 'termina con corte');
    const cajon = Array.from(bytes).join(',').indexOf([0x1B, 0x70, 0x00, 0x19, 0xFA].join(','));
    assert.ok(cajon > 0, 'abre el cajón');

    const lineas = lineasDeTexto(bytes);
    lineas.forEach(l => assert.ok(l.length <= columnas, ancho + ' mm: línea más ancha que el papel: «' + l + '»'));
    assert.ok(lineas.some(l => /8 588,50|8 588,00/.test(l)), 'el total aparece');
    assert.ok(lineas.some(l => l.endsWith('#6 400,00')), 'el subtotal del producto queda a la derecha');
    assert.ok(lineas.includes('   * sin cebolla'), 'la nota va con sangría');
    assert.ok(lineas.includes('   #3 200,00 c/u'));
    assert.ok(lineas.some(l => l.includes('5060112260 ')), 'la clave se parte en grupos');
    if (process.env.VER_TICKET) console.log(`--- ${ancho} mm ---\n` + lineas.join('\n'));
}

// Logo: 16×2 píxeles, mitad negra y mitad transparente → GS v 0 con 2 bytes por fila
const rgba = [];
for (let y = 0; y < 2; y++) for (let x = 0; x < 16; x++) rgba.push(...(x < 8 ? [0, 0, 0, 255] : [0, 0, 0, 0]));
const logo = I._rasterizar(rgba, 16, 2);
assert.deepStrictEqual(logo, { anchoBytes: 2, alto: 2, datos: [0xFF, 0x00, 0xFF, 0x00] });
const conLogo = Array.from(I.construirTicket(datos, { ancho: 58 }, logo));
assert.deepStrictEqual(conLogo.slice(5, 21), [0x1B, 0x61, 1, 0x1D, 0x76, 0x30, 0x00, 2, 0, 2, 0, 0xFF, 0x00, 0xFF, 0x00, 0x0A], 'el logo va primero y centrado');
// Gris medio difuminado: aproximadamente la mitad de los puntos en negro
const gris = I._rasterizar(new Array(64 * 64).fill(0).flatMap(() => [128, 128, 128, 255]), 64, 64);
const negros = gris.datos.reduce((n, b) => n + b.toString(2).split('1').length - 1, 0);
assert.ok(negros > 64 * 64 * 0.4 && negros < 64 * 64 * 0.6, 'difuminado: ' + negros);

// Sin cajón no se manda el pulso
const sinCajon = Array.from(I.construirTicket(datos, { ancho: 80, cajon: false })).join(',');
assert.strictEqual(sinCajon.indexOf([0x1B, 0x70, 0x00, 0x19, 0xFA].join(',')), -1);

// Comanda de cocina: sin precios, con la mesa, las notas y el corte de papel
const comanda = Array.from(I.construirComanda({
    estacion: 'Parrilla', lugar: 'MESA 4', pedido: 15, ronda: 2, hora: '12:30', atiende: 'Sofía',
    lineas: [{ cantidad: 2, nombre: 'Casado', nota: 'sin cebolla' }], observaciones: 'Alergia al maní',
}, { ancho: 80 }));
const textoComanda = Buffer.from(comanda.filter(b => b >= 0x20 && b < 0x7F)).toString('latin1');
['PARRILLA', 'MESA 4', 'Pedido #15', 'Ronda 2', '2 x CASADO', '>> sin cebolla', 'NOTA: Alergia al man'].forEach(t =>
    assert.ok(textoComanda.includes(t), 'la comanda lleva ' + t));
assert.ok(!textoComanda.includes('¢') && !/\d+,\d\d/.test(textoComanda), 'la comanda no lleva precios');
assert.deepStrictEqual(comanda.slice(-4), [0x1D, 0x56, 0x42, 0x00], 'la comanda termina con el corte');

// La comandera guarda su impresora aparte de la de la caja
I.perfil('comandera');
assert.strictEqual(I.configuracion().tipo, 'sistema');
I.perfil(null);

// Una impresora guardada en un navegador que no la soporta vuelve al diálogo del sistema
memoria['impresora-termica'] = JSON.stringify({ tipo: 'bluetooth', ancho: 58, nombre: 'MPT-II' });
assert.strictEqual(I.configurada(), false);
I.imprimir(datos).then(r => { assert.strictEqual(r, false); console.log('impresora-termica: ok'); });
