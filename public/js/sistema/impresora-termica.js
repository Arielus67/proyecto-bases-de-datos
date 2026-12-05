/*
 * Impresora térmica de tickets (ESC/POS) para cualquier dispositivo.
 *
 * Conexión directa (sin diálogo de impresión, con corte de papel y cajón de dinero):
 *   - Bluetooth: el navegador muestra las impresoras cercanas y se elige una (Chrome y Edge en
 *     Android, Windows, macOS, Linux y ChromeOS).
 *   - USB: impresoras conectadas al equipo (Chrome y Edge en computadoras y Android).
 *   - Puerto serie: impresoras USB-serie y Bluetooth clásicas emparejadas (Chrome y Edge en computadoras).
 * Impresora del sistema (respaldo universal): el diálogo de impresión del navegador. Es lo que se usa en
 * iPhone y iPad (AirPrint), con impresoras de red o wifi instaladas en el equipo y en cualquier navegador.
 *
 * Los navegadores solo dejan conectar una impresora después de que la persona toca un botón: no se
 * puede buscar en segundo plano. La elección se guarda en este dispositivo (localStorage).
 *
 * Uso: ImpresoraTermica.imprimir(datosDelTicket) → true si imprimió directo; false si se debe usar
 * window.print(). ImpresoraTermica.abrirPanel() abre la configuración.
 */
(function (global) {
    'use strict';

    // La comandera guarda su impresora aparte (perfil «comandera»): un mismo equipo puede tener
    // la de tickets de la caja y la de la cocina
    let CLAVE = 'impresora-termica';
    const COLUMNAS = { 58: 32, 80: 48 };

    // Servicios BLE de las impresoras térmicas más comunes (genéricas chinas, Xprinter, MUNBYN,
    // Goojprt, Phomemo, módulos ISSC/Microchip y HM-10). Sin declararlos el navegador no deja escribir.
    const SERVICIOS_BLE = [
        '000018f0-0000-1000-8000-00805f9b34fb',
        'e7810a71-73ae-499d-8c15-faa9aef0c3f2',
        '49535343-fe7d-4ae5-8fa9-9fafd205e455',
        '0000ff00-0000-1000-8000-00805f9b34fb',
        '0000ffe0-0000-1000-8000-00805f9b34fb',
        '0000fee7-0000-1000-8000-00805f9b34fb',
        '0000ae30-0000-1000-8000-00805f9b34fb',
        '0000ae3a-0000-1000-8000-00805f9b34fb',
    ];

    const soporte = {
        bluetooth: () => typeof navigator !== 'undefined' && !!navigator.bluetooth && typeof navigator.bluetooth.requestDevice === 'function',
        usb: () => typeof navigator !== 'undefined' && !!navigator.usb && typeof navigator.usb.requestDevice === 'function',
        serial: () => typeof navigator !== 'undefined' && !!navigator.serial && typeof navigator.serial.requestPort === 'function',
    };

    // ------------------------------------------------------------------ Configuración del dispositivo

    function leerConfig() {
        try {
            const guardada = JSON.parse(global.localStorage.getItem(CLAVE) || 'null');
            if (guardada && typeof guardada === 'object') {
                return Object.assign(configPorDefecto(), guardada);
            }
        } catch (e) { /* configuración dañada: se usa la de fábrica */ }
        return configPorDefecto();
    }

    function configPorDefecto() {
        return { tipo: 'sistema', ancho: 80, cajon: false, logo: true, nombre: '', ref: null, baudios: 9600 };
    }

    function guardarConfig(config) {
        try { global.localStorage.setItem(CLAVE, JSON.stringify(config)); } catch (e) { /* modo privado */ }
    }

    // ------------------------------------------------------------------ Codificación ESC/POS

    // Página de códigos 850 (Europa occidental): todas las letras del español. «₡» no existe en
    // ninguna página de códigos de estas impresoras: se imprime «¢», como se usa en Costa Rica.
    const CP850 = {
        'Ç': 0x80, 'ü': 0x81, 'é': 0x82, 'â': 0x83, 'ä': 0x84, 'à': 0x85, 'ç': 0x87, 'ê': 0x88, 'ë': 0x89,
        'è': 0x8A, 'ï': 0x8B, 'î': 0x8C, 'ì': 0x8D, 'Ä': 0x8E, 'É': 0x90, 'ô': 0x93, 'ö': 0x94, 'ò': 0x95,
        'û': 0x96, 'ù': 0x97, 'Ö': 0x99, 'Ü': 0x9A, '×': 0x9E, 'á': 0xA0, 'í': 0xA1, 'ó': 0xA2, 'ú': 0xA3,
        'ñ': 0xA4, 'Ñ': 0xA5, 'ª': 0xA6, 'º': 0xA7, '¿': 0xA8, '¡': 0xAD, '«': 0xAE, '»': 0xAF, 'Á': 0xB5,
        'Â': 0xB6, 'À': 0xB7, '¢': 0xBD, 'Í': 0xD6, 'Ó': 0xE0, 'Ú': 0xE9, '°': 0xF8, '·': 0xFA,
    };
    const REEMPLAZOS = { '₡': '¢', ' ': ' ', ' ': ' ', '–': '-', '—': '-', '‘': "'", '’': "'", '“': '"', '”': '"', '…': '...', '•': '·' };

    function bytesDeTexto(texto) {
        const salida = [];
        for (const original of String(texto)) {
            const c = REEMPLAZOS[original] || original;
            for (const ch of c) {
                const codigo = ch.charCodeAt(0);
                if (codigo >= 0x20 && codigo < 0x7F) {
                    salida.push(codigo);
                } else if (CP850[ch] !== undefined) {
                    salida.push(CP850[ch]);
                } else {
                    // Sin equivalente: la letra sin tilde, o «?»
                    const base = ch.normalize('NFD').replace(/[̀-ͯ]/g, '');
                    const b = base.charCodeAt(0);
                    salida.push(base.length && b >= 0x20 && b < 0x7F ? b : 0x3F);
                }
            }
        }
        return salida;
    }

    function largo(texto) {
        return Array.from(String(texto)).length;
    }

    /** Parte un texto en líneas de como máximo `ancho` caracteres, sin cortar palabras si se puede. */
    function partir(texto, ancho) {
        const lineas = [];
        let actual = '';
        String(texto).split(/\s+/).filter(Boolean).forEach(palabra => {
            while (largo(palabra) > ancho) {
                if (actual) { lineas.push(actual); actual = ''; }
                const letras = Array.from(palabra);
                lineas.push(letras.slice(0, ancho).join(''));
                palabra = letras.slice(ancho).join('');
            }
            if (!actual) {
                actual = palabra;
            } else if (largo(actual) + 1 + largo(palabra) <= ancho) {
                actual += ' ' + palabra;
            } else {
                lineas.push(actual);
                actual = palabra;
            }
        });
        if (actual) lineas.push(actual);
        return lineas.length ? lineas : [''];
    }

    class TicketEscPos {
        constructor(ancho) {
            this.columnas = COLUMNAS[ancho] || COLUMNAS[80];
            this.datos = [];
            this.comando(0x1B, 0x40);       // ESC @  inicializar
            this.comando(0x1B, 0x74, 2);    // ESC t 2  página de códigos 850
        }

        comando(...bytes) { this.datos.push(...bytes); return this; }
        alinear(modo) { return this.comando(0x1B, 0x61, { izquierda: 0, centro: 1, derecha: 2 }[modo] || 0); }
        negrita(activa) { return this.comando(0x1B, 0x45, activa ? 1 : 0); }
        grande(activa) { return this.comando(0x1D, 0x21, activa ? 0x11 : 0x00); }
        texto(t) { this.datos.push(...bytesDeTexto(t)); return this; }
        salto(n = 1) { for (let i = 0; i < n; i++) this.datos.push(0x0A); return this; }

        /** Párrafo partido al ancho del papel (la mitad de columnas en letra grande). */
        parrafo(t, opciones = {}) {
            const sangria = ' '.repeat(opciones.sangria || 0);
            const ancho = (opciones.grande ? Math.floor(this.columnas / 2) : this.columnas) - sangria.length;
            this.alinear(opciones.alinear || 'izquierda').negrita(!!opciones.negrita).grande(!!opciones.grande);
            partir(t, ancho).forEach(linea => this.texto(sangria + linea).salto());
            return this.grande(false).negrita(false).alinear('izquierda');
        }

        /** Texto a la izquierda y monto a la derecha; si no caben, el texto ocupa varias líneas. */
        fila(izquierda, derecha, opciones = {}) {
            const der = String(derecha);
            const disponible = this.columnas - largo(der) - 1;
            const lineas = partir(izquierda, Math.max(8, disponible));
            this.alinear('izquierda').negrita(!!opciones.negrita);
            lineas.forEach((linea, i) => {
                if (i < lineas.length - 1) {
                    this.texto(linea).salto();
                } else if (largo(linea) + 1 + largo(der) <= this.columnas) {
                    this.texto(linea + ' '.repeat(this.columnas - largo(linea) - largo(der)) + der).salto();
                } else {
                    this.texto(linea).salto().texto(' '.repeat(Math.max(0, this.columnas - largo(der))) + der).salto();
                }
            });
            return this.negrita(false);
        }

        separador() { return this.alinear('izquierda').texto('-'.repeat(this.columnas)).salto(); }

        /** Código de barras CODE128 con el texto debajo (cabe en papel de 58 mm). */
        codigoBarras(valor) {
            const limpio = String(valor).replace(/[^\x20-\x7E]/g, '').slice(0, 40);
            if (!limpio) return this;
            const datos = [0x7B, 0x42, ...bytesDeTexto(limpio)]; // «{B»: juego de caracteres B
            return this.alinear('centro')
                .comando(0x1D, 0x68, 60)   // GS h  alto
                .comando(0x1D, 0x77, 2)    // GS w  ancho del módulo
                .comando(0x1D, 0x48, 2)    // GS H  texto debajo
                .comando(0x1D, 0x6B, 73, datos.length, ...datos)
                .salto()
                .alinear('izquierda');
        }

        /** Imagen en blanco y negro (GS v 0), centrada. `imagen`: { anchoBytes, alto, datos }. */
        imagen(imagen) {
            if (!imagen || !imagen.alto) return this;
            const x = imagen.anchoBytes;
            return this.alinear('centro')
                .comando(0x1D, 0x76, 0x30, 0x00, x & 0xFF, (x >> 8) & 0xFF, imagen.alto & 0xFF, (imagen.alto >> 8) & 0xFF)
                .comando(...imagen.datos)
                .salto()
                .alinear('izquierda');
        }

        /** Pulso al cajón de dinero conectado a la impresora (conector RJ11, pin 2). */
        abrirCajon() { return this.comando(0x1B, 0x70, 0x00, 0x19, 0xFA); }

        cortar() { return this.salto(3).comando(0x1D, 0x56, 0x42, 0x00); } // GS V B 0: avanza y corta

        bytes() { return new Uint8Array(this.datos); }
    }

    function monto(valor) {
        const n = Number(valor) || 0;
        const [enteros, decimales] = Math.abs(n).toFixed(2).split('.');
        return (n < 0 ? '-' : '') + '¢' + enteros.replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ',' + decimales;
    }

    /**
     * Arma el ticket ESC/POS con los datos que entrega la página (ver cajero/facturas/ticket.blade.php).
     * { encabezado: [{texto, negrita?, grande?}], items: [{cantidad, nombre, unitario, nota?}],
     *   totales: [[etiqueta, monto]], total: [etiqueta, monto], datos: [[etiqueta, texto]],
     *   codigo?: texto, clave?: texto, pie: [texto] }
     */
    function construirTicket(datos, config, logo) {
        const t = new TicketEscPos(config.ancho);

        if (logo) t.imagen(logo);

        (datos.encabezado || []).forEach(linea => t.parrafo(linea.texto, { alinear: 'centro', negrita: linea.negrita, grande: linea.grande }));
        t.separador();

        (datos.items || []).forEach(item => {
            t.fila(item.cantidad + ' x ' + item.nombre, monto(item.cantidad * item.unitario), { negrita: true });
            if (Number(item.cantidad) !== 1) t.parrafo(monto(item.unitario) + ' c/u', { sangria: 3 });
            if (item.nota) t.parrafo('* ' + item.nota, { sangria: 3 });
        });
        t.separador();

        (datos.totales || []).forEach(([etiqueta, valor]) => t.fila(etiqueta, typeof valor === 'number' ? monto(valor) : valor));
        if (datos.total) {
            const etiqueta = datos.total[0];
            const valor = monto(datos.total[1]);
            // En letra doble caben la mitad de columnas: se usa solo si la línea completa cabe
            const mitad = Math.floor(t.columnas / 2);
            t.salto();
            if (largo(etiqueta) + 1 + largo(valor) <= mitad) {
                t.alinear('izquierda').negrita(true).grande(true)
                    .texto(etiqueta + ' '.repeat(mitad - largo(etiqueta) - largo(valor)) + valor).salto()
                    .grande(false).negrita(false);
            } else {
                t.fila(etiqueta, valor, { negrita: true });
            }
        }
        t.separador();

        (datos.datos || []).forEach(([etiqueta, valor]) => t.fila(etiqueta, valor));

        if (datos.codigo) t.salto().codigoBarras(datos.codigo);
        if (datos.clave) {
            t.salto().parrafo('Clave numérica', { alinear: 'centro' });
            // 50 dígitos: se parten en grupos para que se lean en papel angosto
            t.parrafo(String(datos.clave).replace(/(\d{10})(?=\d)/g, '$1 '), { alinear: 'centro' });
        }
        (datos.pie || []).forEach(linea => t.parrafo(linea, { alinear: 'centro' }));

        if (config.cajon && datos.abrirCajon !== false) t.abrirCajon();
        return t.cortar().bytes();
    }

    /**
     * Comanda para la cocina o el bar: sin precios, letra grande y lo que hay que preparar.
     * { estacion, lugar, orden?, cliente?, ronda, hora, atiende?, observaciones?, reimpresion?,
     *   lineas: [{cantidad, nombre, nota?}] }
     */
    function construirComanda(datos, config) {
        const t = new TicketEscPos(config.ancho);
        if (datos.reimpresion) t.parrafo('** REIMPRESIÓN **', { alinear: 'centro', negrita: true });
        t.parrafo(String(datos.estacion || 'COCINA').toUpperCase(), { alinear: 'centro', negrita: true });
        t.parrafo(datos.lugar || '', { alinear: 'centro', negrita: true, grande: true });
        if (datos.orden) t.parrafo('ORDEN #' + datos.orden, { alinear: 'centro', negrita: true, grande: true });
        if (datos.cliente) t.parrafo(String(datos.cliente).toUpperCase(), { alinear: 'centro', negrita: true });
        t.fila('Pedido #' + datos.pedido + (datos.ronda > 1 ? ' · Ronda ' + datos.ronda : ''), datos.hora || '');
        if (datos.atiende) t.parrafo('Atiende: ' + datos.atiende);
        t.separador();

        (datos.lineas || []).forEach(linea => {
            t.parrafo(linea.cantidad + ' x ' + String(linea.nombre).toUpperCase(), { negrita: true, grande: true });
            if (linea.nota) t.parrafo('>> ' + linea.nota, { sangria: 2, negrita: true });
        });

        if (datos.observaciones) {
            t.separador();
            t.parrafo('NOTA: ' + datos.observaciones, { negrita: true });
        }

        t.separador();
        return t.cortar().bytes();
    }

    /**
     * Convierte píxeles RGBA a puntos de impresora (1 = negro) con difuminado Floyd–Steinberg,
     * para que los grises y colores del logo se vean como en una impresora térmica.
     */
    function rasterizar(rgba, ancho, alto) {
        const anchoBytes = Math.ceil(ancho / 8);
        const gris = new Float32Array(ancho * alto);
        for (let i = 0; i < ancho * alto; i++) {
            const a = rgba[i * 4 + 3] / 255; // lo transparente es papel
            gris[i] = 255 - a * (255 - (0.299 * rgba[i * 4] + 0.587 * rgba[i * 4 + 1] + 0.114 * rgba[i * 4 + 2]));
        }
        const datos = new Array(anchoBytes * alto).fill(0);
        for (let y = 0; y < alto; y++) {
            for (let x = 0; x < ancho; x++) {
                const i = y * ancho + x;
                const negro = gris[i] < 128;
                const error = gris[i] - (negro ? 0 : 255);
                if (negro) datos[y * anchoBytes + (x >> 3)] |= 0x80 >> (x & 7);
                if (x + 1 < ancho) gris[i + 1] += error * 7 / 16;
                if (y + 1 < alto) {
                    if (x > 0) gris[i + ancho - 1] += error * 3 / 16;
                    gris[i + ancho] += error * 5 / 16;
                    if (x + 1 < ancho) gris[i + ancho + 1] += error / 16;
                }
            }
        }
        return { anchoBytes, alto, datos };
    }

    /** Descarga el logo y lo deja listo para imprimir (como máximo la mitad del papel y 120 puntos de alto). */
    const logosListos = {};
    async function prepararLogo(url, anchoPapel) {
        if (!url || typeof document === 'undefined' || typeof Image === 'undefined') return null;
        const clave = url + '|' + anchoPapel;
        if (clave in logosListos) return logosListos[clave];
        logosListos[clave] = await new Promise(resolver => {
            const img = new Image();
            img.onload = () => {
                try {
                    const puntos = anchoPapel === 58 ? 384 : 576;
                    const escala = Math.min(1, (puntos / 2) / img.naturalWidth, 120 / img.naturalHeight);
                    const ancho = Math.max(8, Math.round(img.naturalWidth * escala));
                    const alto = Math.max(1, Math.round(img.naturalHeight * escala));
                    const lienzo = document.createElement('canvas');
                    lienzo.width = ancho;
                    lienzo.height = alto;
                    const ctx = lienzo.getContext('2d');
                    ctx.drawImage(img, 0, 0, ancho, alto);
                    resolver(rasterizar(ctx.getImageData(0, 0, ancho, alto).data, ancho, alto));
                } catch (e) {
                    resolver(null); // sin logo, el ticket se imprime igual
                }
            };
            img.onerror = () => resolver(null);
            img.src = url;
        });
        return logosListos[clave];
    }

    // ------------------------------------------------------------------ Conexiones

    const pausa = ms => new Promise(resolver => setTimeout(resolver, ms));
    let conexion = null; // { tipo, enviar(bytes), cerrar() }

    async function conectarBluetooth(dispositivo) {
        const servidor = await dispositivo.gatt.connect();
        let caracteristica = null;

        for (const servicio of await servidor.getPrimaryServices()) {
            for (const c of await servicio.getCharacteristics()) {
                if (c.properties.write || c.properties.writeWithoutResponse) { caracteristica = c; break; }
            }
            if (caracteristica) break;
        }

        if (!caracteristica) {
            dispositivo.gatt.disconnect();
            throw new Error('Ese equipo Bluetooth no recibe datos de impresión. Elija la impresora en la lista.');
        }

        const sinRespuesta = caracteristica.properties.writeWithoutResponse;
        return {
            tipo: 'bluetooth',
            async enviar(bytes) {
                // Paquetes de 20 bytes: el tamaño que acepta cualquier impresora BLE
                for (let i = 0; i < bytes.length; i += 20) {
                    const parte = bytes.slice(i, i + 20);
                    if (sinRespuesta) {
                        await caracteristica.writeValueWithoutResponse(parte);
                        await pausa(8);
                    } else {
                        await caracteristica.writeValueWithResponse(parte);
                    }
                }
            },
            cerrar() { if (dispositivo.gatt.connected) dispositivo.gatt.disconnect(); },
        };
    }

    async function conectarUsb(dispositivo) {
        await dispositivo.open();
        if (dispositivo.configuration === null) await dispositivo.selectConfiguration(1);

        let interfaz = null;
        let salida = null;
        for (const i of dispositivo.configuration.interfaces) {
            for (const alterna of i.alternates) {
                const ep = alterna.endpoints.find(e => e.direction === 'out' && e.type === 'bulk');
                if (ep) { interfaz = i.interfaceNumber; salida = ep.endpointNumber; break; }
            }
            if (salida !== null) break;
        }

        if (salida === null) {
            await dispositivo.close();
            throw new Error('Ese equipo USB no es una impresora de tickets.');
        }

        try {
            await dispositivo.claimInterface(interfaz);
        } catch (e) {
            await dispositivo.close().catch(() => {});
            throw new Error('Windows o el controlador de la impresora no la deja usar directo desde el navegador. '
                + 'Use «Impresora del sistema» o, en Windows, instale el controlador WinUSB para esa impresora.');
        }

        return {
            tipo: 'usb',
            async enviar(bytes) {
                for (let i = 0; i < bytes.length; i += 4096) await dispositivo.transferOut(salida, bytes.slice(i, i + 4096));
            },
            cerrar() { dispositivo.close().catch(() => {}); },
        };
    }

    async function conectarSerial(puerto, baudios) {
        if (!puerto.writable) await puerto.open({ baudRate: Number(baudios) || 9600 });
        return {
            tipo: 'serial',
            async enviar(bytes) {
                const escritor = puerto.writable.getWriter();
                try { await escritor.write(bytes); } finally { escritor.releaseLock(); }
            },
            cerrar() { puerto.close().catch(() => {}); },
        };
    }

    /** Elegir una impresora nueva (abre el selector del navegador: requiere un toque). */
    async function buscar(tipo) {
        const config = leerConfig();
        if (conexion) { conexion.cerrar(); conexion = null; }

        if (tipo === 'bluetooth') {
            const dispositivo = await navigator.bluetooth.requestDevice({ acceptAllDevices: true, optionalServices: SERVICIOS_BLE });
            conexion = await conectarBluetooth(dispositivo);
            Object.assign(config, { tipo, nombre: dispositivo.name || 'Impresora Bluetooth', ref: { id: dispositivo.id } });
        } else if (tipo === 'usb') {
            const dispositivo = await navigator.usb.requestDevice({ filters: [] });
            conexion = await conectarUsb(dispositivo);
            Object.assign(config, {
                tipo,
                nombre: [dispositivo.manufacturerName, dispositivo.productName].filter(Boolean).join(' ') || 'Impresora USB',
                ref: { vendorId: dispositivo.vendorId, productId: dispositivo.productId, serialNumber: dispositivo.serialNumber || null },
            });
        } else if (tipo === 'serial') {
            const puerto = await navigator.serial.requestPort();
            conexion = await conectarSerial(puerto, config.baudios);
            const info = puerto.getInfo ? puerto.getInfo() : {};
            Object.assign(config, { tipo, nombre: 'Impresora por puerto serie', ref: { usbVendorId: info.usbVendorId || null, usbProductId: info.usbProductId || null } });
        } else {
            throw new Error('Tipo de impresora desconocido.');
        }

        guardarConfig(config);
        return config;
    }

    /** Vuelve a conectar la impresora guardada; si el navegador no lo permite sin preguntar, la pide de nuevo. */
    async function conexionActiva(config) {
        if (conexion && conexion.tipo === config.tipo) return conexion;

        if (config.tipo === 'usb') {
            const ref = config.ref || {};
            const dispositivo = (await navigator.usb.getDevices()).find(d => d.vendorId === ref.vendorId && d.productId === ref.productId
                && (!ref.serialNumber || d.serialNumber === ref.serialNumber));
            if (!dispositivo) throw new Error('La impresora USB no está conectada. Revise el cable o búsquela de nuevo en «Impresora».');
            conexion = await conectarUsb(dispositivo);
        } else if (config.tipo === 'serial') {
            const ref = config.ref || {};
            const puertos = await navigator.serial.getPorts();
            const puerto = puertos.find(p => {
                const info = p.getInfo ? p.getInfo() : {};
                return !ref.usbVendorId || (info.usbVendorId === ref.usbVendorId && info.usbProductId === ref.usbProductId);
            }) || (puertos.length === 1 ? puertos[0] : null);
            if (!puerto) throw new Error('La impresora por puerto serie no está disponible. Búsquela de nuevo en «Impresora».');
            conexion = await conectarSerial(puerto, config.baudios);
        } else if (config.tipo === 'bluetooth') {
            let dispositivo = null;
            if (typeof navigator.bluetooth.getDevices === 'function') {
                dispositivo = (await navigator.bluetooth.getDevices()).find(d => d.id === (config.ref || {}).id) || null;
            }
            if (!dispositivo) {
                // Este navegador no recuerda la impresora entre páginas: se elige otra vez (un toque)
                dispositivo = await navigator.bluetooth.requestDevice({ acceptAllDevices: true, optionalServices: SERVICIOS_BLE });
                config.ref = { id: dispositivo.id };
                config.nombre = dispositivo.name || config.nombre;
                guardarConfig(config);
            }
            conexion = await conectarBluetooth(dispositivo);
        }

        return conexion;
    }

    /**
     * Imprime el ticket. Devuelve true si salió por la impresora térmica y false si se debe usar la
     * impresora del sistema (window.print). Lanza un Error con un mensaje claro si la impresora falla.
     */
    async function imprimir(datos) {
        const config = leerConfig();
        if (config.tipo === 'sistema' || !soporte[config.tipo] || !soporte[config.tipo]()) return false;

        const logo = config.logo !== false ? await prepararLogo(datos.logo, config.ancho) : null;
        return enviar(config, construirTicket(datos, config, logo));
    }

    /** Igual que imprimir(), con el formato de comanda de cocina. */
    async function imprimirComanda(datos) {
        const config = leerConfig();
        if (config.tipo === 'sistema' || !soporte[config.tipo] || !soporte[config.tipo]()) return false;

        return enviar(config, construirComanda(datos, config));
    }

    async function enviar(config, bytes) {
        try {
            await (await conexionActiva(config)).enviar(bytes);
        } catch (error) {
            if (conexion) { conexion.cerrar(); conexion = null; }
            if (error && error.name === 'NotFoundError') throw new Error('No se eligió ninguna impresora.');
            throw error instanceof Error ? error : new Error(String(error));
        }
        return true;
    }

    // ------------------------------------------------------------------ Panel de configuración

    function datosDePrueba(config) {
        return {
            encabezado: [{ texto: 'PRUEBA DE IMPRESIÓN', negrita: true, grande: true }, { texto: 'Arqenta System' }],
            items: [{ cantidad: 1, nombre: 'Café chorreado', unitario: 1200 }, { cantidad: 2, nombre: 'Gallo pinto con huevo', unitario: 3200, nota: 'Sin natilla' }],
            totales: [['Subtotal', 7600], ['IVA (13%)', 988]],
            total: ['TOTAL', 8588],
            datos: [['Papel', config.ancho + ' mm'], ['Conexión', config.nombre || config.tipo], ['Acentos', 'áéíóú ñÑ ¿¡ ₡']],
            logo: (() => {
                const nodo = document.getElementById('ticket-termico');
                try { return nodo ? JSON.parse(nodo.textContent).logo : null; } catch (e) { return null; }
            })(),
            codigo: 'PRUEBA-0001',
            pie: ['Si lee esto completo y con tildes, la impresora quedó lista.'],
            abrirCajon: false,
        };
    }

    function crear(etiqueta, atributos = {}, hijos = []) {
        const nodo = document.createElement(etiqueta);
        Object.entries(atributos).forEach(([k, v]) => {
            if (k === 'texto') nodo.textContent = v;
            else if (v === true) nodo.setAttribute(k, '');
            else if (v !== false && v !== null && v !== undefined) nodo.setAttribute(k, v);
        });
        hijos.forEach(h => nodo.append(h));
        return nodo;
    }

    let panel = null;

    function abrirPanel() {
        if (!panel) panel = construirPanel();
        refrescarPanel();
        panel.dialogo.showModal();
    }

    function construirPanel() {
        const estado = crear('p', { class: 'impresora-termica__estado', role: 'status', 'aria-live': 'polite' });
        const mensaje = crear('p', { class: 'impresora-termica__mensaje', role: 'alert', hidden: true });

        const botones = crear('div', { class: 'impresora-termica__buscar' });
        [
            ['bluetooth', 'ti-bluetooth', 'Buscar impresoras Bluetooth cercanas'],
            ['usb', 'ti-usb', 'Conectar impresora USB'],
            ['serial', 'ti-plug-connected', 'Puerto serie o Bluetooth emparejada'],
        ].forEach(([tipo, icono, texto]) => {
            if (!soporte[tipo]()) return;
            const boton = crear('button', { type: 'button', class: 'impresora-termica__boton', 'data-buscar': tipo }, [
                crear('i', { class: 'ti ' + icono, 'aria-hidden': 'true' }), crear('span', { texto }),
            ]);
            botones.append(boton);
        });

        const sinDirecta = crear('p', { class: 'impresora-termica__ayuda', texto: 'Este navegador no puede conectarse directo a una impresora térmica (pasa en iPhone, iPad, Safari y Firefox). '
            + 'Los tickets se imprimen con el diálogo del sistema: AirPrint o la impresora instalada en el equipo, incluidas las de red o wifi.' });
        sinDirecta.hidden = botones.children.length > 0;

        const ancho = crear('fieldset', { class: 'impresora-termica__grupo' }, [crear('legend', { texto: 'Ancho del papel' })]);
        [58, 80].forEach(mm => {
            ancho.append(crear('label', { class: 'impresora-termica__opcion' }, [
                crear('input', { type: 'radio', name: 'impresora-ancho', value: String(mm) }), crear('span', { texto: mm + ' mm' }),
            ]));
        });

        const cajon = crear('label', { class: 'impresora-termica__casilla' }, [
            crear('input', { type: 'checkbox', name: 'impresora-cajon' }), crear('span', { texto: 'Abrir el cajón de dinero al imprimir' }),
        ]);

        const conLogo = crear('label', { class: 'impresora-termica__casilla' }, [
            crear('input', { type: 'checkbox', name: 'impresora-logo' }), crear('span', { texto: 'Imprimir el logo del restaurante' }),
        ]);

        const baudios = crear('label', { class: 'impresora-termica__casilla', hidden: !soporte.serial() }, [
            crear('span', { texto: 'Velocidad del puerto serie' }),
            crear('select', { name: 'impresora-baudios' }, [9600, 19200, 38400, 57600, 115200].map(b => crear('option', { value: String(b), texto: b + ' baudios' }))),
        ]);

        const probar = crear('button', { type: 'button', class: 'impresora-termica__accion impresora-termica__accion--principal', 'data-probar': true }, [
            crear('i', { class: 'ti ti-printer', 'aria-hidden': 'true' }), crear('span', { texto: 'Imprimir prueba' }),
        ]);
        const sistema = crear('button', { type: 'button', class: 'impresora-termica__accion', 'data-sistema': true, texto: 'Usar la impresora del sistema' });
        const cerrar = crear('button', { type: 'button', class: 'impresora-termica__cerrar', 'aria-label': 'Cerrar' }, [crear('i', { class: 'ti ti-x', 'aria-hidden': 'true' })]);

        const dialogo = crear('dialog', { class: 'impresora-termica', 'aria-labelledby': 'impresora-termica-titulo' }, [
            crear('div', { class: 'impresora-termica__cabeza' }, [crear('h2', { id: 'impresora-termica-titulo', texto: 'Impresora de tickets' }), cerrar]),
            estado,
            crear('p', { class: 'impresora-termica__ayuda', texto: 'Encienda la impresora y tóquela en la lista. La elección queda guardada en este dispositivo.' }),
            botones, sinDirecta, ancho, conLogo, cajon, baudios, mensaje,
            crear('div', { class: 'impresora-termica__pie' }, [sistema, probar]),
        ]);
        document.body.append(dialogo);

        const avisar = (texto, error) => {
            mensaje.textContent = texto;
            mensaje.hidden = !texto;
            mensaje.classList.toggle('impresora-termica__mensaje--error', !!error);
        };

        botones.addEventListener('click', async evento => {
            const boton = evento.target.closest('[data-buscar]');
            if (!boton) return;
            avisar('');
            boton.disabled = true;
            try {
                const config = await buscar(boton.dataset.buscar);
                avisar('Conectada: ' + config.nombre + '. Imprima una prueba para confirmar.');
            } catch (error) {
                avisar(error && error.name === 'NotFoundError' ? 'No se eligió ninguna impresora.' : (error.message || 'No se pudo conectar la impresora.'), true);
            } finally {
                boton.disabled = false;
                refrescarPanel();
            }
        });

        ancho.addEventListener('change', evento => {
            const config = leerConfig();
            config.ancho = Number(evento.target.value) === 58 ? 58 : 80;
            guardarConfig(config);
            refrescarPanel();
        });
        cajon.querySelector('input').addEventListener('change', evento => {
            const config = leerConfig();
            config.cajon = evento.target.checked;
            guardarConfig(config);
        });
        conLogo.querySelector('input').addEventListener('change', evento => {
            const config = leerConfig();
            config.logo = evento.target.checked;
            guardarConfig(config);
        });
        baudios.querySelector('select').addEventListener('change', evento => {
            const config = leerConfig();
            config.baudios = Number(evento.target.value) || 9600;
            guardarConfig(config);
            if (conexion && conexion.tipo === 'serial') { conexion.cerrar(); conexion = null; }
        });

        probar.addEventListener('click', async () => {
            avisar('');
            probar.disabled = true;
            try {
                const directa = await imprimir(datosDePrueba(leerConfig()));
                if (directa) avisar('Prueba enviada a la impresora.');
                else avisar('Se usa la impresora del sistema: los tickets abren el diálogo de impresión.');
            } catch (error) {
                avisar(error.message || 'La impresora no respondió.', true);
            } finally {
                probar.disabled = false;
            }
        });

        sistema.addEventListener('click', () => {
            if (conexion) { conexion.cerrar(); conexion = null; }
            const config = leerConfig();
            Object.assign(config, { tipo: 'sistema', nombre: '', ref: null });
            guardarConfig(config);
            avisar('Listo: los tickets se imprimen con el diálogo del sistema.');
            refrescarPanel();
        });

        cerrar.addEventListener('click', () => dialogo.close());
        dialogo.addEventListener('click', evento => { if (evento.target === dialogo) dialogo.close(); });

        return { dialogo, estado, ancho, cajon, conLogo, baudios };
    }

    function refrescarPanel() {
        if (!panel) return;
        const config = leerConfig();
        const nombres = { bluetooth: 'Bluetooth', usb: 'USB', serial: 'Puerto serie' };
        panel.estado.textContent = config.tipo === 'sistema'
            ? 'Ahora: impresora del sistema (diálogo de impresión).'
            : 'Ahora: ' + (config.nombre || 'impresora') + ' · ' + nombres[config.tipo] + ' · ' + config.ancho + ' mm.';
        panel.ancho.querySelectorAll('input').forEach(i => { i.checked = Number(i.value) === Number(config.ancho); });
        panel.cajon.querySelector('input').checked = !!config.cajon;
        panel.conLogo.querySelector('input').checked = config.logo !== false;
        panel.baudios.querySelector('select').value = String(config.baudios || 9600);
        mostrarNombre();
    }

    /** Los botones «Impresora» muestran el nombre de la impresora elegida en este dispositivo. */
    function mostrarNombre() {
        const config = leerConfig();
        document.querySelectorAll('[data-impresora-nombre]').forEach(n => {
            n.textContent = config.tipo === 'sistema' ? 'Impresora' : (config.nombre || 'Impresora');
        });
    }

    function configurada() {
        const config = leerConfig();
        return config.tipo !== 'sistema' && !!soporte[config.tipo] && soporte[config.tipo]();
    }

    /** Usa una impresora guardada aparte en este dispositivo (p. ej. «comandera»). */
    function perfil(nombre) {
        CLAVE = 'impresora-termica' + (nombre ? '-' + nombre : '');
        if (conexion) { conexion.cerrar(); conexion = null; }
        if (typeof document !== 'undefined') mostrarNombre();
    }

    const api = { imprimir, imprimirComanda, construirComanda, perfil, abrirPanel, configurada, configuracion: leerConfig, construirTicket, monto, _bytesDeTexto: bytesDeTexto, _partir: partir, _rasterizar: rasterizar };
    global.ImpresoraTermica = api;

    if (typeof document !== 'undefined') {
        document.addEventListener('click', evento => {
            if (evento.target.closest && evento.target.closest('[data-abrir-impresora]')) {
                evento.preventDefault();
                abrirPanel();
            }
        });
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mostrarNombre); else mostrarNombre();
    }
})(typeof window !== 'undefined' ? window : globalThis);
