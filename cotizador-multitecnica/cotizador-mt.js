(() => {
  const CFG = window.MT_CONFIG || {};
  const DRAFT_KEY = "mt_cotizador_draft_v1";
  const money = new Intl.NumberFormat("es-CL", {
    style: "currency",
    currency: "CLP",
    maximumFractionDigits: 0
  });

  const els = {
    form: document.getElementById("quote-form"),
    presets: document.getElementById("preset-chips"),
    items: document.getElementById("items-list"),
    addItem: document.getElementById("btn-add-item"),
    discountType: document.getElementById("discount_type"),
    discountValue: document.getElementById("discount_value"),
    discountReason: document.getElementById("discount_reason"),
    taxMode: document.getElementById("tax_mode"),
    rowSubtotal: document.getElementById("row-subtotal"),
    rowDiscount: document.getElementById("row-discount"),
    rowNeto: document.getElementById("row-neto"),
    rowIva: document.getElementById("row-iva"),
    labelNeto: document.getElementById("label-neto"),
    labelIva: document.getElementById("label-iva"),
    labelTotal: document.getElementById("label-total"),
    totalItems: document.getElementById("total-items"),
    totalDiscount: document.getElementById("total-discount"),
    totalNeto: document.getElementById("total-neto"),
    totalIva: document.getElementById("total-iva"),
    totalFinal: document.getElementById("total-final"),
    stickyLabel: document.getElementById("sticky-label"),
    stickyTotal: document.getElementById("sticky-total"),
    previewBtn: document.getElementById("btn-preview"),
    generateBtn: document.getElementById("btn-generate"),
    previewPostForm: document.getElementById("preview-post-form"),
    previewCsrf: document.getElementById("preview-csrf"),
    previewPayload: document.getElementById("preview-payload"),
    logoutBtn: document.getElementById("btn-logout"),
    rut: document.getElementById("cliente_rut"),
    rutHint: document.getElementById("rut-hint"),
    editBanner: document.getElementById("edit-banner"),
    editBannerText: document.getElementById("edit-banner-text"),
    cancelEditBtn: document.getElementById("btn-cancel-edit"),
    colaBar: document.getElementById("cola-bar"),
    colaSelect: document.getElementById("cola-select"),
    colaLoadBtn: document.getElementById("btn-cola-load"),
    sheet: document.getElementById("result-sheet"),
    resultNumber: document.getElementById("result-number"),
    resultMsg: document.getElementById("result-msg"),
    resultDownload: document.getElementById("result-download"),
    resultWa: document.getElementById("result-whatsapp"),
    resultNew: document.getElementById("result-new"),
    resultClose: document.getElementById("result-close"),
    historySearch: document.getElementById("history-search"),
    historyStatus: document.getElementById("history-status-filter"),
    historyList: document.getElementById("history-list"),
    historyEmpty: document.getElementById("history-empty"),
    settingsForm: document.getElementById("settings-form"),
    tabQuote: document.getElementById("tab-quote"),
    tabHistory: document.getElementById("tab-history"),
    tabSettings: document.getElementById("tab-settings"),
    toast: document.getElementById("mt-toast")
  };

  let items = [];
  let itemSeq = 0;
  let editId = "";
  let editNumber = "";
  let historyCache = [];
  let colaClients = [];
  let toastTimer = null;

  const uid = () => {
    itemSeq += 1;
    return "mt-" + itemSeq + "-" + Date.now().toString(36);
  };

  const esc = (v) =>
    String(v == null ? "" : v)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");

  const val = (id) => {
    const n = document.getElementById(id);
    return n ? String(n.value || "").trim() : "";
  };

  const setVal = (id, v) => {
    const n = document.getElementById(id);
    if (!n || v == null) return;
    n.value = v;
  };

  const toast = (msg) => {
    if (!els.toast) return;
    els.toast.textContent = msg;
    els.toast.hidden = false;
    window.clearTimeout(toastTimer);
    toastTimer = window.setTimeout(() => {
      els.toast.hidden = true;
    }, 3400);
  };

  const fmtClp = (n) => money.format(Math.round(Number(n) || 0)).replace(/\u00a0/g, " ");
  const parseMoney = (v) => {
    const n = Number(String(v).replace(/[^\d]/g, ""));
    return Number.isFinite(n) ? n : 0;
  };

  const cleanPhone = (v) => {
    let d = String(v || "").replace(/\D+/g, "");
    if (d.length === 9 && d.startsWith("9")) d = "56" + d;
    return d.length >= 11 ? d : "";
  };

  const cleanRut = (v) => String(v || "").replace(/[^0-9kK]/g, "").toUpperCase();
  const formatRut = (v) => {
    const raw = cleanRut(v);
    if (raw.length < 2) return raw;
    return raw.slice(0, -1).replace(/\B(?=(\d{3})+(?!\d))/g, ".") + "-" + raw.slice(-1);
  };
  const validRut = (v) => {
    const raw = cleanRut(v);
    if (raw.length < 2) return false;
    const body = raw.slice(0, -1);
    const dv = raw.slice(-1);
    let sum = 0;
    let mul = 2;
    for (let i = body.length - 1; i >= 0; i -= 1) {
      sum += Number(body.charAt(i)) * mul;
      mul = mul === 7 ? 2 : mul + 1;
    }
    const exp = 11 - (sum % 11);
    const chk = exp === 11 ? "0" : exp === 10 ? "K" : String(exp);
    return chk === dv;
  };

  const blankItem = () => ({ id: uid(), descripcion: "", cantidad: 1, precio: 0 });

  const calc = () => {
    const itemsSum = items.reduce((acc, it) => {
      const q = Math.max(0, Number(it.cantidad) || 0);
      const p = Math.max(0, Number(it.precio) || 0);
      return acc + Math.round(q * p);
    }, 0);
    const dType = els.discountType.value === "pct" ? "pct" : "clp";
    const dVal = Math.max(0, Number(els.discountValue.value) || 0);
    const disc = dType === "pct"
      ? Math.round(itemsSum * Math.min(100, dVal) / 100)
      : Math.round(Math.min(itemsSum, dVal));
    const after = Math.max(0, itemsSum - disc);
    const mode = els.taxMode.value || "final";
    let neto = after;
    let iva = 0;
    let total = after;
    if (mode === "neto_mas_iva") {
      iva = Math.round(neto * 0.19);
      total = neto + iva;
    } else if (mode === "iva_incluido") {
      neto = Math.round(total / 1.19);
      iva = total - neto;
    }
    return { itemsSum, disc, dType, dVal, mode, neto, iva, total };
  };

  const renderTotals = () => {
    const t = calc();
    els.rowSubtotal.hidden = t.disc <= 0;
    els.rowDiscount.hidden = t.disc <= 0;
    els.totalItems.textContent = fmtClp(t.itemsSum);
    els.totalDiscount.textContent = "-" + fmtClp(t.disc);

    if (t.mode === "neto_mas_iva") {
      els.rowNeto.hidden = false;
      els.rowIva.hidden = false;
      els.labelNeto.textContent = "Neto";
      els.labelIva.textContent = "IVA 19%";
      els.labelTotal.textContent = "Total a pagar";
      els.stickyLabel.textContent = "Total + IVA";
    } else if (t.mode === "iva_incluido") {
      els.rowNeto.hidden = false;
      els.rowIva.hidden = false;
      els.labelNeto.textContent = "Neto (ref.)";
      els.labelIva.textContent = "IVA 19% incluido";
      els.labelTotal.textContent = "Total (IVA incl.)";
      els.stickyLabel.textContent = "Total (IVA incl.)";
    } else {
      els.rowNeto.hidden = true;
      els.rowIva.hidden = true;
      els.labelTotal.textContent = "Total final";
      els.stickyLabel.textContent = "Total final";
    }

    els.totalNeto.textContent = fmtClp(t.neto);
    els.totalIva.textContent = fmtClp(t.iva);
    els.totalFinal.textContent = fmtClp(t.total);
    els.stickyTotal.textContent = fmtClp(t.total);
  };

  const autosizeDescs = () => {
    els.items.querySelectorAll("textarea.item-desc").forEach((n) => {
      n.style.height = "auto";
      n.style.height = Math.max(96, n.scrollHeight) + "px";
    });
  };

  const renderItems = () => {
    const priceLabel = els.taxMode.value === "neto_mas_iva" ? "Precio unit. neto" : "Precio unitario";
    els.items.innerHTML = items
      .map((item, idx) => {
        const sub = Math.round((Number(item.cantidad) || 0) * (Number(item.precio) || 0));
        return `
          <article class="item-card" data-id="${item.id}">
            <div class="item-card__top">
              <strong>Ítem ${idx + 1}</strong>
              <div class="item-card__actions">
                <button type="button" data-action="up" ${idx === 0 ? "disabled" : ""} aria-label="Subir ítem">↑</button>
                <button type="button" data-action="down" ${idx === items.length - 1 ? "disabled" : ""} aria-label="Bajar ítem">↓</button>
                <button type="button" data-action="dup">Duplicar</button>
                <button type="button" class="is-danger" data-action="del" ${items.length < 2 ? "disabled" : ""}>Eliminar</button>
              </div>
            </div>
            <label>
              <span>Descripción <small>(admite viñetas y varias líneas)</small></span>
              <textarea class="item-desc" data-field="descripcion" rows="4" placeholder="Ej: Suministro e instalación Split Inverter 12.000 BTU…">${esc(item.descripcion)}</textarea>
            </label>
            <div class="grid-2">
              <label>
                <span>Cantidad</span>
                <div class="qty-stepper">
                  <button type="button" data-action="qty-dec" aria-label="Restar 1">−</button>
                  <input type="number" inputmode="decimal" min="0" step="1" data-field="cantidad" value="${item.cantidad}">
                  <button type="button" data-action="qty-inc" aria-label="Sumar 1">+</button>
                </div>
              </label>
              <label>
                <span>${priceLabel}</span>
                <input type="text" inputmode="numeric" data-field="precio" value="${item.precio ? fmtClp(item.precio) : ""}" placeholder="$0">
              </label>
            </div>
            <p class="item-subtotal">Subtotal: ${fmtClp(sub)}</p>
          </article>`;
      })
      .join("");
    autosizeDescs();
    renderTotals();
  };

  const renderPresets = () => {
    const presets = Array.isArray(CFG.presets) ? CFG.presets : [];
    els.presets.innerHTML = presets
      .map(
        (p) => `<button class="preset-chip" type="button" data-preset="${esc(p.key)}">+ ${esc(p.chip)}</button>`
      )
      .join("");
  };

  const addPreset = (presetKey, qty = 1) => {
    const presets = Array.isArray(CFG.presets) ? CFG.presets : [];
    const p = presets.find((x) => x.key === presetKey);
    if (!p) return;
    const emptyIdx = items.findIndex((it) => !it.descripcion.trim() && Number(it.precio) === 0);
    const newItem = {
      id: uid(),
      descripcion: p.descripcion || "",
      cantidad: Math.max(1, Number(qty) || 1),
      precio: Number(p.precio) || 0
    };
    if (emptyIdx >= 0) items[emptyIdx] = newItem;
    else items.push(newItem);
    renderItems();
    saveDraft();
    toast("Agregado: " + p.chip);
  };

  const collectPayload = () => {
    const t = calc();
    return {
      id: editId,
      number: editNumber,
      cliente: {
        nombre: val("cliente_nombre"),
        rut: val("cliente_rut"),
        telefono: val("cliente_telefono"),
        direccion: val("cliente_direccion"),
        email: val("cliente_email")
      },
      items: items.map((it) => ({
        descripcion: String(it.descripcion || "").trim(),
        cantidad: Math.max(0, Number(it.cantidad) || 0),
        precio: Math.max(0, Math.round(Number(it.precio) || 0))
      })),
      tax_mode: t.mode,
      discount_type: t.dType,
      discount_value: t.dVal,
      discount_reason: val("discount_reason"),
      validez_dias: Math.max(1, Math.min(90, Number(val("validez_dias")) || 15)),
      garantia: val("garantia"),
      forma_pago: val("forma_pago"),
      condiciones: val("condiciones"),
      contact_whatsapp: val("contact_whatsapp")
    };
  };

  const saveDraft = () => {
    if (editId) return;
    try {
      localStorage.setItem(DRAFT_KEY, JSON.stringify({ ...collectPayload(), itemsRaw: items }));
    } catch {}
  };

  const loadDraft = () => {
    try {
      const raw = localStorage.getItem(DRAFT_KEY);
      if (!raw) return false;
      const d = JSON.parse(raw);
      if (!d || typeof d !== "object") return false;
      setVal("cliente_nombre", d.cliente?.nombre || "");
      setVal("cliente_rut", d.cliente?.rut || "");
      setVal("cliente_telefono", d.cliente?.telefono || "");
      setVal("cliente_direccion", d.cliente?.direccion || "");
      setVal("cliente_email", d.cliente?.email || "");
      if (d.contact_whatsapp) setVal("contact_whatsapp", d.contact_whatsapp);
      setVal("discount_type", d.discount_type || "clp");
      setVal("discount_value", d.discount_value || 0);
      setVal("discount_reason", d.discount_reason || "");
      setVal("tax_mode", d.tax_mode || "final");
      setVal("validez_dias", d.validez_dias || 15);
      if (d.garantia) setVal("garantia", d.garantia);
      if (d.forma_pago) setVal("forma_pago", d.forma_pago);
      if (d.condiciones) setVal("condiciones", d.condiciones);
      if (Array.isArray(d.itemsRaw) && d.itemsRaw.length) {
        items = d.itemsRaw.map((it) => ({
          id: it.id || uid(),
          descripcion: it.descripcion || "",
          cantidad: Number(it.cantidad) || 1,
          precio: Number(it.precio) || 0
        }));
      }
      return true;
    } catch {
      return false;
    }
  };

  const clearDraft = () => {
    try { localStorage.removeItem(DRAFT_KEY); } catch {}
  };

  const validate = (requireItems = true) => {
    const p = collectPayload();
    if (!p.cliente.nombre) return "Ingresa el nombre del cliente.";
    if (p.cliente.rut && !validRut(p.cliente.rut)) return "El RUT ingresado no es válido (puedes dejarlo vacío si es boleta).";
    if (requireItems) {
      const valid = p.items.filter((it) => it.descripcion && it.cantidad > 0);
      if (!valid.length) return "Agrega al menos un ítem con descripción y cantidad.";
    }
    return "";
  };

  const api = async (url, options = {}) => {
    const headers = Object.assign(
      { "Content-Type": "application/json", "X-CSRF-Token": CFG.csrf || "" },
      options.headers || {}
    );
    const res = await fetch(url, Object.assign({}, options, { headers, credentials: "same-origin" }));
    const data = await res.json().catch(() => ({ ok: false, error: "Respuesta inválida." }));
    if (res.status === 401) {
      window.location.href = "index.php";
      throw new Error("Sesión expirada.");
    }
    if (!res.ok || data.ok === false) {
      throw new Error(data.error || "No se pudo completar la operación.");
    }
    if (data.csrf) {
      CFG.csrf = data.csrf;
      if (els.previewCsrf) els.previewCsrf.value = data.csrf;
    }
    return data;
  };

  const absoluteUrl = (rel) => {
    try { return new URL(rel, window.location.href).href; }
    catch { return rel; }
  };

  const showResult = (data) => {
    const q = data.quote || data;
    els.resultNumber.textContent = q.number || "Cotización";
    els.resultMsg.textContent = data.warning
      ? data.warning
      : (data.engine === "api2pdf"
          ? "PDF generado en la nube y guardado en el historial."
          : "Cotización guardada. Toca “Abrir / Descargar PDF” y elige Guardar como PDF.");
    const pdfHref = data.pdf_url || q.pdf_url || q.preview_url || "#";
    const previewHref = data.preview_url || q.preview_url || pdfHref;
    els.resultDownload.href = pdfHref;
    const shareUrl = absoluteUrl(data.engine === "api2pdf" ? pdfHref : previewHref);
    const target = cleanPhone(q.cliente?.telefono) || cleanPhone(CFG.company?.whatsapp);
    const msg = `Hola ${q.cliente?.nombre || ""}, te envío la cotización ${q.number || ""} de ${CFG.company?.name || "MultiTécnica"} por un total de ${fmtClp(q.total || 0)}.`;
    const waText = data.engine === "api2pdf" ? `${msg}\n${shareUrl}` : msg;
    els.resultWa.href = target ? `https://wa.me/${target}?text=${encodeURIComponent(waText)}` : "#";
    els.sheet.hidden = false;
  };

  const setEditMode = (id, number) => {
    editId = id || "";
    editNumber = number || "";
    els.editBanner.hidden = !editId;
    if (editId) {
      els.editBannerText.textContent = `Editando ${editNumber} (se actualizará al guardar)`;
      els.generateBtn.textContent = "Actualizar PDF";
    } else {
      els.generateBtn.textContent = "Guardar PDF";
    }
  };

  const resetQuote = () => {
    setEditMode("", "");
    els.form.reset();
    els.discountType.value = "clp";
    els.discountValue.value = "0";
    els.taxMode.value = "final";
    setVal("validez_dias", 15);
    setVal("garantia", "90 días en mano de obra · garantía oficial en equipo");
    setVal("forma_pago", "Transferencia o efectivo. 50% al confirmar, saldo al entregar.");
    setVal("condiciones", "Instalación básica sujeta a revisión en terreno (punto eléctrico existente y largo estándar de línea). Trabajos adicionales o repuestos se informan antes de ejecutar. Valores en pesos chilenos (CLP).");
    items = [blankItem()];
    clearDraft();
    renderItems();
    els.rutHint.hidden = true;
    els.sheet.hidden = true;
  };

  const fillFromQuote = (q, asEdit) => {
    setEditMode(asEdit ? q.id : "", asEdit ? q.number : "");
    setVal("cliente_nombre", q.cliente?.nombre || "");
    setVal("cliente_rut", q.cliente?.rut || "");
    setVal("cliente_telefono", q.cliente?.telefono || "");
    setVal("cliente_direccion", q.cliente?.direccion || "");
    setVal("cliente_email", q.cliente?.email || "");
    const savedContact = q.contact_whatsapp || q.company?.whatsapp || "";
    if (savedContact) setVal("contact_whatsapp", savedContact);
    setVal("discount_type", q.discount_type || "clp");
    setVal("discount_value", q.discount_value || 0);
    setVal("discount_reason", q.discount_reason || "");
    setVal("tax_mode", q.tax_mode || "final");
    setVal("validez_dias", q.validez_dias || 15);
    setVal("garantia", q.garantia || "90 días en mano de obra");
    setVal("forma_pago", q.forma_pago || "");
    setVal("condiciones", q.condiciones || "");
    items = (q.items || []).map((it) => ({
      id: uid(),
      descripcion: it.descripcion || "",
      cantidad: Number(it.cantidad) || 1,
      precio: Number(it.precio) || 0
    }));
    if (!items.length) items = [blankItem()];
    renderItems();
    switchTab("quote");
    toast(asEdit ? `Editando ${q.number}` : `Duplicada desde ${q.number}`);
  };

  const loadColaClients = async () => {
    try {
      const data = await api("api.php?action=cola_clients");
      colaClients = Array.isArray(data.clients) ? data.clients : [];
      if (!colaClients.length) {
        els.colaBar.hidden = true;
        return;
      }
      els.colaSelect.innerHTML =
        '<option value="">Seleccionar cliente en espera / agendado…</option>' +
        colaClients
          .map(
            (c, i) =>
              `<option value="${i}">${esc(c.nombre)} · ${esc(c.sector)} — ${esc(c.servicio_label)}</option>`
          )
          .join("");
      els.colaBar.hidden = false;
    } catch {
      els.colaBar.hidden = true;
    }
  };

  const renderHistory = () => {
    const q = String(els.historySearch.value || "").trim().toLowerCase();
    const st = els.historyStatus.value || "all";
    const list = historyCache.filter((row) => {
      if (st !== "all" && (row.status || "pendiente") !== st) return false;
      if (!q) return true;
      const hay = [row.number, row.cliente?.nombre, row.cliente?.rut, row.cliente?.telefono].join(" ").toLowerCase();
      return hay.indexOf(q) !== -1;
    });
    els.historyEmpty.hidden = list.length > 0;
    els.historyList.innerHTML = list
      .map((row) => {
        const when = row.created_at ? new Date(row.created_at).toLocaleDateString("es-CL") : "";
        const status = row.status || "pendiente";
        const href = row.pdf_url || row.preview_url || ("preview.php?id=" + encodeURIComponent(row.id));
        const target = cleanPhone(row.cliente?.telefono);
        const waMsg = `Hola ${row.cliente?.nombre || ""}, te comparto seguimiento de la cotización ${row.number || ""} (${fmtClp(row.total || 0)}) de MultiTécnica.`;
        return `
          <article class="history-card" data-id="${esc(row.id)}">
            <div class="history-card__top">
              <span><strong>${esc(row.number || "")}</strong> · ${esc(when)}</span>
              <select class="status-select is-${esc(status)}" data-action="status" aria-label="Estado">
                <option value="pendiente"${status === "pendiente" ? " selected" : ""}>Pendiente</option>
                <option value="aceptada"${status === "aceptada" ? " selected" : ""}>Aceptada</option>
                <option value="rechazada"${status === "rechazada" ? " selected" : ""}>Rechazada</option>
              </select>
            </div>
            <h3>${esc(row.cliente?.nombre || "Sin nombre")}</h3>
            <p>${row.cliente?.rut ? esc(row.cliente.rut) + " · " : ""}<strong>${fmtClp(row.total || 0)}</strong></p>
            <div class="history-card__actions">
              <a class="btn btn--primary" href="${esc(href)}" target="_blank" rel="noopener">Ver / PDF</a>
              ${target ? `<a class="btn btn--wa" href="https://wa.me/${target}?text=${encodeURIComponent(waMsg)}" target="_blank" rel="noopener">WhatsApp</a>` : ""}
              <button class="btn btn--ghost" type="button" data-action="edit">Editar</button>
              <button class="btn btn--ghost" type="button" data-action="dup">Duplicar</button>
              <button class="btn btn--danger" type="button" data-action="del">Eliminar</button>
            </div>
          </article>`;
      })
      .join("");
  };

  const loadHistory = async () => {
    const data = await api("history.php?action=list");
    historyCache = Array.isArray(data.quotes) ? data.quotes : [];
    renderHistory();
  };

  const switchTab = (name) => {
    document.querySelectorAll(".tabs__btn").forEach((b) => {
      b.classList.toggle("is-active", b.getAttribute("data-tab") === name);
    });
    els.tabQuote.hidden = name !== "quote";
    els.tabHistory.hidden = name !== "history";
    els.tabSettings.hidden = name !== "settings";
    document.body.classList.toggle("is-history", name === "history");
    document.body.classList.toggle("is-settings", name === "settings");
    if (name === "history") loadHistory().catch((e) => toast(e.message));
  };

  /* Events */
  els.presets.addEventListener("click", (e) => {
    const btn = e.target.closest("[data-preset]");
    if (btn) addPreset(btn.getAttribute("data-preset"));
  });

  els.addItem.addEventListener("click", () => {
    items.push(blankItem());
    renderItems();
    saveDraft();
  });

  els.items.addEventListener("click", (e) => {
    const btn = e.target.closest("button[data-action]");
    if (!btn) return;
    const card = btn.closest(".item-card");
    const idx = items.findIndex((it) => it.id === card?.getAttribute("data-id"));
    if (idx < 0) return;
    const act = btn.getAttribute("data-action");
    if (act === "del" && items.length > 1) items.splice(idx, 1);
    else if (act === "dup") items.splice(idx + 1, 0, { ...items[idx], id: uid() });
    else if (act === "up" && idx > 0) [items[idx - 1], items[idx]] = [items[idx], items[idx - 1]];
    else if (act === "down" && idx < items.length - 1) [items[idx], items[idx + 1]] = [items[idx + 1], items[idx]];
    else if (act === "qty-inc") items[idx].cantidad = (Number(items[idx].cantidad) || 0) + 1;
    else if (act === "qty-dec") items[idx].cantidad = Math.max(0, (Number(items[idx].cantidad) || 0) - 1);
    renderItems();
    saveDraft();
  });

  els.items.addEventListener("input", (e) => {
    const field = e.target.getAttribute("data-field");
    if (!field) return;
    const card = e.target.closest(".item-card");
    const item = items.find((it) => it.id === card?.getAttribute("data-id"));
    if (!item) return;
    if (field === "descripcion") {
      item.descripcion = e.target.value;
      e.target.style.height = "auto";
      e.target.style.height = Math.max(96, e.target.scrollHeight) + "px";
    } else if (field === "cantidad") {
      item.cantidad = Number(e.target.value) || 0;
    } else if (field === "precio") {
      item.precio = parseMoney(e.target.value);
    }
    const sub = card.querySelector(".item-subtotal");
    if (sub) sub.textContent = "Subtotal: " + fmtClp(Math.round((Number(item.cantidad) || 0) * (Number(item.precio) || 0)));
    renderTotals();
    saveDraft();
  });

  els.items.addEventListener("blur", (e) => {
    if (e.target.getAttribute("data-field") !== "precio") return;
    const card = e.target.closest(".item-card");
    const item = items.find((it) => it.id === card?.getAttribute("data-id"));
    if (item) e.target.value = item.precio ? fmtClp(item.precio) : "";
  }, true);

  [els.discountType, els.discountValue, els.discountReason, els.taxMode].forEach((n) => {
    n?.addEventListener("input", () => { renderTotals(); saveDraft(); });
    n?.addEventListener("change", () => { renderItems(); saveDraft(); });
  });

  els.form.addEventListener("input", () => saveDraft());

  els.rut.addEventListener("blur", () => {
    const raw = els.rut.value.trim();
    if (!raw) {
      els.rutHint.hidden = true;
      return;
    }
    els.rut.value = formatRut(raw);
    const ok = validRut(els.rut.value);
    els.rutHint.hidden = false;
    els.rutHint.textContent = ok ? "RUT válido" : "RUT inválido (puedes dejarlo vacío si es boleta)";
    els.rutHint.className = "field-hint " + (ok ? "is-ok" : "is-error");
  });

  els.colaLoadBtn.addEventListener("click", () => {
    const idx = els.colaSelect.value;
    if (idx === "") return;
    const c = colaClients[Number(idx)];
    if (!c) return;
    setVal("cliente_nombre", c.nombre);
    setVal("cliente_telefono", c.telefono);
    setVal("cliente_direccion", [c.direccion, c.sector].filter(Boolean).join(", "));
    items = [];
    const presets = Array.isArray(CFG.presets) ? CFG.presets : [];
    const match = presets.find((p) => (p.cola_keys || []).includes(c.servicio_key));
    if (match) {
      items.push({
        id: uid(),
        descripcion: match.descripcion,
        cantidad: c.cantidad || 1,
        precio: Number(match.precio) || Math.max(0, (c.precio_cliente || 0) - (c.traslado || 0))
      });
    } else {
      items.push({
        id: uid(),
        descripcion: c.servicio_label || "Servicio HVAC",
        cantidad: c.cantidad || 1,
        precio: Math.max(0, (c.precio_cliente || 0) - (c.traslado || 0))
      });
    }
    if (Number(c.traslado) > 0) {
      const tr = presets.find((p) => p.key === "traslado");
      items.push({
        id: uid(),
        descripcion: tr ? tr.descripcion : "Traslado técnico fuera de Copiapó urbano",
        cantidad: 1,
        precio: Number(c.traslado)
      });
    }
    renderItems();
    saveDraft();
    toast("Cliente cargado desde Cola FIFO.");
  });

  els.previewBtn.addEventListener("click", () => {
    const err = validate(false);
    if (err) { toast(err); return; }
    els.previewCsrf.value = CFG.csrf || "";
    els.previewPayload.value = JSON.stringify(collectPayload());
    els.previewPostForm.submit();
  });

  els.generateBtn.addEventListener("click", async () => {
    const err = validate(true);
    if (err) { toast(err); return; }
    els.generateBtn.disabled = true;
    const prevTxt = els.generateBtn.textContent;
    els.generateBtn.textContent = "Guardando…";
    try {
      const data = await api("pdf.php", {
        method: "POST",
        body: JSON.stringify({ csrf: CFG.csrf, quote: collectPayload() })
      });
      if (!editId) clearDraft();
      setEditMode(data.quote.id, data.quote.number);
      showResult(data);
    } catch (e) {
      toast(e.message);
    } finally {
      els.generateBtn.disabled = false;
      els.generateBtn.textContent = editId ? "Actualizar PDF" : prevTxt;
    }
  });

  els.cancelEditBtn.addEventListener("click", resetQuote);
  els.resultNew.addEventListener("click", resetQuote);
  els.resultClose.addEventListener("click", () => { els.sheet.hidden = true; });

  els.logoutBtn.addEventListener("click", async () => {
    try { await api("auth.php", { method: "POST", body: JSON.stringify({ action: "logout" }) }); } catch {}
    window.location.href = "index.php";
  });

  document.querySelectorAll(".tabs__btn").forEach((b) => {
    b.addEventListener("click", () => switchTab(b.getAttribute("data-tab")));
  });

  els.historySearch.addEventListener("input", renderHistory);
  els.historyStatus.addEventListener("change", renderHistory);

  els.historyList.addEventListener("change", async (e) => {
    if (e.target.getAttribute("data-action") !== "status") return;
    const card = e.target.closest(".history-card");
    const id = card?.getAttribute("data-id");
    const status = e.target.value;
    try {
      const data = await api("history.php", {
        method: "POST",
        body: JSON.stringify({ action: "status", id, status, csrf: CFG.csrf })
      });
      const row = historyCache.find((r) => r.id === id);
      if (row) row.status = data.quote.status;
      renderHistory();
      toast("Estado actualizado a " + status + ".");
    } catch (err) {
      toast(err.message);
    }
  });

  els.historyList.addEventListener("click", async (e) => {
    const btn = e.target.closest("button[data-action]");
    if (!btn) return;
    const card = btn.closest(".history-card");
    const id = card?.getAttribute("data-id");
    const row = historyCache.find((r) => r.id === id);
    if (!row) return;
    const act = btn.getAttribute("data-action");
    if (act === "edit") fillFromQuote(row, true);
    else if (act === "dup") fillFromQuote(row, false);
    else if (act === "del") {
      if (!window.confirm(`¿Eliminar cotización ${row.number || ""}?`)) return;
      try {
        await api("history.php", { method: "POST", body: JSON.stringify({ action: "delete", id, csrf: CFG.csrf }) });
        historyCache = historyCache.filter((r) => r.id !== id);
        renderHistory();
        toast("Cotización eliminada.");
      } catch (err) {
        toast(err.message);
      }
    }
  });

  els.settingsForm.addEventListener("submit", async (e) => {
    e.preventDefault();
    const btn = document.getElementById("btn-save-settings");
    btn.disabled = true;
    try {
      const data = await api("settings.php", {
        method: "POST",
        body: JSON.stringify({
          action: "save",
          csrf: CFG.csrf,
          company: {
            name: val("set-name"),
            tagline: val("set-tagline"),
            rut: val("set-rut"),
            phone: val("set-phone"),
            email: val("set-email"),
            address: val("set-address"),
            bank_details: val("set-bank")
          },
          current_pin: val("set-current-pin"),
          new_pin: val("set-new-pin")
        })
      });
      CFG.company = data.company;
      setVal("set-current-pin", "");
      setVal("set-new-pin", "");
      toast(data.pin_changed ? "Ajustes y nuevo PIN guardados." : "Datos de empresa guardados.");
    } catch (err) {
      toast(err.message);
    } finally {
      btn.disabled = false;
    }
  });

  renderPresets();
  if (!loadDraft() || !items.length) {
    items = [blankItem()];
  }
  renderItems();
  loadColaClients();
})();
