const visor = document.querySelector("#visor");
const visorTitulo = document.querySelector("#visor-titulo");
const visorCuerpo = document.querySelector("#visor-cuerpo");
let vistaUrl = "";

const cerrarVisor = () => {
    visor?.classList.add("oculto");
    if (visorCuerpo) {
        visorCuerpo.replaceChildren();
    }
    if (vistaUrl) {
        URL.revokeObjectURL(vistaUrl);
        vistaUrl = "";
    }
};

const tablaTexto = (texto) => {
    const lineas = texto.split(/\r\n|\n|\r/).filter((linea) => linea.trim() !== "").slice(0, 40);
    const separador = (lineas[0]?.split(";").length ?? 0) > (lineas[0]?.split(",").length ?? 0) ? ";" : ",";
    const tabla = document.createElement("table");
    tabla.className = "tabla";
    lineas.forEach((linea) => {
        const fila = document.createElement("tr");
        linea.split(separador).slice(0, 12).forEach((celda) => {
            const td = document.createElement("td");
            td.textContent = celda.trim();
            fila.appendChild(td);
        });
        tabla.appendChild(fila);
    });
    return tabla;
};

const abrirVista = async (archivo) => {
    if (!visor || !visorTitulo || !visorCuerpo) {
        return;
    }
    cerrarVisor();
    visorTitulo.textContent = archivo.name;
    visor.classList.remove("oculto");
    const extension = archivo.name.split(".").pop()?.toLowerCase() ?? "";
    if (extension === "pdf") {
        vistaUrl = URL.createObjectURL(archivo);
        const marco = document.createElement("iframe");
        marco.className = "visor-marco";
        marco.title = archivo.name;
        marco.src = vistaUrl;
        visorCuerpo.appendChild(marco);
        return;
    }
    if (extension === "csv" || extension === "txt") {
        visorCuerpo.appendChild(tablaTexto(await archivo.text()));
        return;
    }
    visorCuerpo.textContent = "Leyendo el archivo…";
    const datos = new FormData();
    datos.append("archivo", archivo);
    try {
        const respuesta = await fetch("../backend/previsualizar.php", { method: "POST", body: datos });
        visorCuerpo.innerHTML = await respuesta.text();
    } catch (error) {
        visorCuerpo.textContent = "No se pudo abrir la vista previa.";
    }
};

document.querySelectorAll(".archivo-input").forEach((input) => {
    input.addEventListener("change", () => {
        const zona = input.closest(".zona-archivo");
        const nombre = zona?.querySelector(".archivo-nombre");
        const archivo = input.files?.[0];
        if (!zona || !nombre) {
            return;
        }
        const cargado = zona.querySelector(".archivo-cargado");
        const texto = nombre.querySelector(".archivo-nombre-texto");
        if (!archivo) {
            zona.classList.remove("lista");
            cargado?.classList.add("oculto");
            if (texto) {
                texto.textContent = "";
            }
            return;
        }
        zona.classList.add("lista");
        if (texto) {
            texto.textContent = archivo.name;
        }
        cargado?.classList.remove("oculto");
    });
});

document.querySelectorAll(".archivo-quitar").forEach((boton) => {
    boton.addEventListener("click", () => {
        const zona = boton.closest(".zona-archivo");
        const input = zona?.querySelector(".archivo-input");
        const cargado = zona?.querySelector(".archivo-cargado");
        const texto = zona?.querySelector(".archivo-nombre-texto");
        if (!zona || !input) {
            return;
        }
        input.value = "";
        zona.classList.remove("lista");
        cargado?.classList.add("oculto");
        if (texto) {
            texto.textContent = "";
        }
    });
});

document.querySelectorAll(".archivo-nombre").forEach((boton) => {
    boton.addEventListener("click", () => {
        const input = boton.closest(".zona-archivo")?.querySelector(".archivo-input");
        const archivo = input?.files?.[0];
        if (archivo) {
            abrirVista(archivo);
        }
    });
});

document.querySelectorAll("[data-exportar]").forEach((boton) => {
    boton.addEventListener("click", (evento) => {
        evento.stopPropagation();
        const barra = boton.parentElement?.querySelector(".exportar-barra");
        const abierta = barra !== null && barra !== undefined && !barra.classList.contains("oculto");
        document.querySelectorAll(".exportar-barra").forEach((otra) => otra.classList.add("oculto"));
        if (!abierta) {
            barra?.classList.remove("oculto");
        }
    });
});

const filtrosResultados = document.querySelector("[data-filtros-resultados]");
if (filtrosResultados) {
    const casillas = [...filtrosResultados.querySelectorAll("[data-filtro-tipo]")];
    const filasResultado = [...document.querySelectorAll("[data-resultados-tabla] tbody tr")];
    const mensajeVacio = document.querySelector("[data-resultado-vacio]");
    const contadorResultados = document.querySelector("[data-resultado-conteo]");
    const enlacesExportar = [...document.querySelectorAll("[data-exportar-filtrado]")];

    const aplicarFiltrosResultados = () => {
        const seleccionados = casillas.filter((casilla) => casilla.checked).map((casilla) => casilla.value);
        let visibles = 0;

        filasResultado.forEach((fila) => {
            fila.hidden = !seleccionados.includes(fila.dataset.tipo);
            if (!fila.hidden) {
                visibles += 1;
            }
        });

        if (contadorResultados) {
            contadorResultados.textContent = `Mostrando ${visibles} de ${filasResultado.length} registros`;
        }
        mensajeVacio?.classList.toggle("oculto", visibles !== 0);

        enlacesExportar.forEach((enlace) => {
            const url = new URL(enlace.href, window.location.href);
            [...url.searchParams.keys()].forEach((clave) => {
                if (/^tipo(?:\[\d+\])?$/.test(clave)) {
                    url.searchParams.delete(clave);
                }
            });
            seleccionados.forEach((tipo, indice) => url.searchParams.append(`tipo[${indice}]`, tipo));
            enlace.href = url.toString();
        });
    };

    casillas.forEach((casilla) => casilla.addEventListener("change", aplicarFiltrosResultados));
    aplicarFiltrosResultados();
}

document.addEventListener("click", (evento) => {
    if (evento.target.closest(".exportar")) {
        return;
    }
    document.querySelectorAll(".exportar-barra").forEach((barra) => barra.classList.add("oculto"));
});

document.querySelector("#visor-cerrar")?.addEventListener("click", cerrarVisor);
document.addEventListener("keydown", (evento) => {
    if (evento.key === "Escape") {
        cerrarVisor();
    }
});
visor?.addEventListener("click", (evento) => {
    if (evento.target === visor) {
        cerrarVisor();
    }
});

const formNueva = document.querySelector("#form-nueva");
if (formNueva) {
    formNueva.addEventListener("submit", (evento) => {
        const aviso = document.querySelector("#aviso-proceso");
        const rfc = document.querySelector("#rfc")?.value.trim() ?? "";
        const archivos = [...document.querySelectorAll(".archivo-input")];
        const alguno = archivos.some((input) => input.files?.length);

        if (rfc.length < 12 || !alguno) {
            evento.preventDefault();
            if (!aviso) {
                return;
            }
            aviso.textContent = alguno
                ? "Escribe un RFC de 12 o 13 caracteres."
                : "Carga al menos un archivo para conciliar.";
            aviso.classList.remove("oculto");
            return;
        }
        const boton = document.querySelector("#btn-procesar");
        if (boton) {
            boton.disabled = true;
            boton.textContent = "Procesando…";
        }
    });
}

const tablaHistorial = document.querySelector("#tabla-historial");
if (tablaHistorial) {
    const filas = [...tablaHistorial.querySelectorAll("tbody tr")];
    const periodo = document.querySelector("#filtro-periodo");
    const rfc = document.querySelector("#filtro-rfc");
    const estado = document.querySelector("#filtro-estado");
    const buscar = document.querySelector("#filtro-buscar");
    const vacio = document.querySelector("#historial-vacio");
    const rango = document.querySelector("#rango-tabla");
    const cuentas = {
        total: document.querySelector("#cuenta-total"),
        ok: document.querySelector("#cuenta-ok"),
        warn: document.querySelector("#cuenta-warn"),
        danger: document.querySelector("#cuenta-danger"),
    };
    if (periodo && rfc && estado && buscar && vacio && rango && cuentas.total) {
    const iniciales = {
        total: cuentas.total.textContent,
        ok: cuentas.ok.textContent,
        warn: cuentas.warn.textContent,
        danger: cuentas.danger.textContent,
        rango: rango.textContent,
    };

    const aplicar = () => {
        const periodoValor = periodo.value;
        const rfcValor = rfc.value.trim().toLowerCase();
        const estadoValor = estado.value;
        const buscarValor = buscar.value.trim().toLowerCase();
        const hayFiltro = periodoValor || rfcValor || estadoValor || buscarValor;
        let visibles = 0;
        let ok = 0;
        let warn = 0;
        let danger = 0;

        filas.forEach((fila) => {
            const coincide =
                (!periodoValor || fila.dataset.periodo === periodoValor) &&
                (!rfcValor || fila.dataset.rfc.toLowerCase().includes(rfcValor)) &&
                (!estadoValor || fila.dataset.estado === estadoValor) &&
                (!buscarValor || fila.dataset.texto.includes(buscarValor) || fila.textContent.toLowerCase().includes(buscarValor));

            fila.classList.toggle("oculto", !coincide);
            if (!coincide) {
                return;
            }
            visibles += 1;
            if (fila.dataset.estado === "Conciliado") ok += 1;
            if (fila.dataset.estado === "Con diferencias" || fila.dataset.estado === "Con inconsistencias") warn += 1;
            if (fila.dataset.estado === "Con omisiones") danger += 1;
        });

        vacio.classList.toggle("oculto", visibles !== 0);
        if (!hayFiltro) {
            cuentas.total.textContent = iniciales.total;
            cuentas.ok.textContent = iniciales.ok;
            cuentas.warn.textContent = iniciales.warn;
            cuentas.danger.textContent = iniciales.danger;
            rango.textContent = iniciales.rango;
            return;
        }
        cuentas.total.textContent = String(visibles);
        cuentas.ok.textContent = String(ok);
        cuentas.warn.textContent = String(warn);
        cuentas.danger.textContent = String(danger);
        rango.textContent = visibles === 0 ? "Sin resultados" : `Mostrando ${visibles} registro${visibles === 1 ? "" : "s"}`;
    };

    document.querySelector("#btn-filtrar")?.addEventListener("click", aplicar);
    document.querySelector("#btn-limpiar")?.addEventListener("click", () => {
        periodo.value = "";
        rfc.value = "";
        estado.value = "";
        buscar.value = "";
        aplicar();
    });
    [periodo, rfc, estado, buscar].forEach((campo) => {
        campo.addEventListener("keydown", (evento) => {
            if (evento.key === "Enter") {
                evento.preventDefault();
                aplicar();
            }
        });
    });
    }
}
