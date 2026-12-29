(() => {
  const cfg = window.COLA_CONFIG || {};
  const MODE = cfg.mode || "admin";
  let currentTab = "en_cola";
  let serverOffset = 0;
  let adminState = { jobs: [], metrics: {}, web_leads: [], tech_url: cfg.techUrl || "" };
  let techState = { en_cola: [], agendados: [], instalados: [] };
  let openPanelJobId = null;
  let openPanelKind = null;

  const esc = (str) =>
    String(str == null ? "" : str)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");

  const clp = (n) => "$" + Math.round(Number(n) || 0).toLocaleString("es-CL");

  const phoneDigits = (phone) => {
    let d = String(phone || "").replace(/\D+/g, "");
    if (d.length === 9 && d.startsWith("9")) d = "56" + d;
    return d;
  };

  const nowSec = () => Math.floor(Date.now() / 1000) + serverOffset;

  const waitBadge = (createdAt) => {
    const diff = Math.max(0, nowSec() - Number(createdAt || 0));
    const hours = Math.floor(diff / 3600);
    const days = Math.floor(hours / 24);
    const mins = Math.floor((diff % 3600) / 60);
    let label = "";
    if (days > 0) label = `Esperando hace ${days}d ${hours % 24}h`;
    else if (hours > 0) label = `Esperando hace ${hours}h ${mins}m`;
    else label = `Esperando hace ${Math.max(1, mins)}m`;

    let cls = "badge badge--wait";
    if (hours >= 24) cls = "badge badge--urgent";
    else if (hours >= 12) cls = "badge badge--warn";
    return `<span class="${cls}">${esc(label)}</span>`;
  };

  let toastTimer = null;
  const toast = (msg) => {
    const el = document.getElementById("cola-toast");
    if (!el) return;
    el.textContent = msg;
    el.hidden = false;
    window.clearTimeout(toastTimer);
    toastTimer = window.setTimeout(() => {
      el.hidden = true;
    }, 3200);
  };

  const apiGet = async (params) => {
    const qs = new URLSearchParams(params).toString();
    const res = await fetch("api.php?" + qs, {
      credentials: "same-origin",
      cache: "no-store"
    });
    const data = await res.json();
    if (!res.ok || !data.ok) {
      throw new Error(data.error || "Error al cargar datos.");
    }
    if (data.server_time) {
      serverOffset = Number(data.server_time) - Math.floor(Date.now() / 1000);
    }
    return data;
  };

  const apiPost = async (payload) => {
    const body = Object.assign({}, payload);
    if (MODE === "admin") body.csrf = cfg.csrf;
    if (MODE === "tech") body.token = cfg.token;
    const res = await fetch("api.php", {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(body)
    });
    const data = await res.json();
    if (!res.ok || !data.ok) {
      throw new Error(data.error || "No se pudo guardar.");
    }
    return data;
  };

  const copyText = async (text, okMsg) => {
    try {
      await navigator.clipboard.writeText(text);
      toast(okMsg);
    } catch {
      const tmp = document.createElement("textarea");
      tmp.value = text;
      document.body.appendChild(tmp);
      tmp.select();
      document.execCommand("copy");
      tmp.remove();
      toast(okMsg);
    }
  };

  const waClientLink = (job) => {
    const digits = phoneDigits(job.telefono);
    if (!digits) return "#";
    const service = job.servicio_label || "instalación de aire acondicionado";
    const msg =
      MODE === "tech"
        ? `Hola ${job.nombre}, te escribo del equipo técnico de Aire Copiapó para coordinar horario de tu ${service} en ${job.sector}.`
        : `Hola ${job.nombre}, te confirmo que ya estás en nuestra agenda de ${service} (${job.sector}). Nuestro técnico te escribirá para coordinar horario.`;
    return "https://wa.me/" + digits + "?text=" + encodeURIComponent(msg);
  };

  const renderInlinePanel = (job) => {
    if (openPanelJobId !== job.id) return "";
    if (openPanelKind === "schedule") {
      return `
        <div class="job-inline-panel" data-panel-for="${esc(job.id)}">
          <label>
            <span>Día y hora acordada</span>
            <input type="text" data-field="scheduled_for" value="${esc(job.scheduled_for || "")}" placeholder="Ej. Jueves 10:00">
          </label>
          <label>
            <span>Nota rápida <small>(opcional)</small></span>
            <textarea data-field="notas_tecnico" rows="2" placeholder="Ej. Confirmado con cliente, lleva escalera">${esc(job.notas_tecnico || "")}</textarea>
          </label>
          <div class="job-inline-actions">
            <button class="btn btn--primary btn--sm" type="button" data-action="save-schedule" data-id="${esc(job.id)}">Guardar como Agendado</button>
            <button class="btn btn--ghost btn--sm" type="button" data-action="close-panel">Cancelar</button>
          </div>
        </div>
      `;
    }
    if (openPanelKind === "note") {
      return `
        <div class="job-inline-panel" data-panel-for="${esc(job.id)}">
          <label>
            <span>Observación / seguimiento</span>
            <textarea data-field="notas_tecnico" rows="2" placeholder="Ej. No contestó, vuelvo a llamar tarde">${esc(job.notas_tecnico || "")}</textarea>
          </label>
          <div class="job-inline-actions">
            <button class="btn btn--primary btn--sm" type="button" data-action="save-note" data-id="${esc(job.id)}">Guardar nota</button>
            <button class="btn btn--ghost btn--sm" type="button" data-action="close-panel">Cancelar</button>
          </div>
        </div>
      `;
    }
    return "";
  };

  const renderJobCard = (job, idx) => {
    const isWait = job.estado === "en_cola";
    const isSched = job.estado === "agendado";
    const isDone = job.estado === "instalado";
    const travel = Number(job.traslado || 0);
    const price = Number(job.precio_cliente || 0);
    const qty = Number(job.cantidad || 1);
    const digits = phoneDigits(job.telefono);
    const telHref = digits ? "tel:+" + digits : "#";

    const posBadge = isWait
      ? `<span class="badge badge--pos">#${idx + 1}${idx === 0 ? " · Más antiguo" : ""}</span>`
      : "";
    const statusBadge = isWait
      ? waitBadge(job.created_at)
      : isSched
      ? `<span class="badge badge--wait">Agendado${job.scheduled_for ? ": " + esc(job.scheduled_for) : ""}</span>`
      : isDone
      ? `<span class="badge badge--ok">Instalado</span>`
      : `<span class="badge badge--urgent">Descartado</span>`;
    const travelBadge = travel > 0 ? `<span class="badge badge--travel">+${esc(clp(travel))} traslado</span>` : "";

    const commissionHtml =
      MODE === "admin"
        ? `
        <div class="commission-pill ${job.comision_pagada ? "is-paid" : ""}">
          <span>Comisión: ${esc(clp(job.comision || 0))} ${qty > 1 ? `(${qty} eq.)` : ""} · ${job.comision_pagada ? "Cobrada" : isDone ? "Por cobrar" : "Al completar"}</span>
          ${
            isDone
              ? `<button class="btn btn--ghost btn--sm" type="button" data-action="toggle-paid" data-id="${esc(job.id)}" data-paid="${job.comision_pagada ? "0" : "1"}">${job.comision_pagada ? "Marcar pendiente" : "Marcar cobrada"}</button>`
              : ""
          }
        </div>`
        : "";

    const buttons = [];
    buttons.push(`<a class="btn btn--wa btn--sm" href="${esc(waClientLink(job))}" target="_blank" rel="noopener">WhatsApp</a>`);
    buttons.push(`<a class="btn btn--ghost btn--sm" href="${esc(telHref)}">Llamar</a>`);

    if (!isDone) {
      buttons.push(`<button class="btn btn--primary btn--sm" type="button" data-action="open-schedule" data-id="${esc(job.id)}">${isSched ? "Reagendar" : "Agendar"}</button>`);
      buttons.push(`<button class="btn btn--accent btn--sm" type="button" data-action="mark-done" data-id="${esc(job.id)}">Instalación hecha</button>`);
    } else if (MODE === "admin") {
      buttons.push(`<button class="btn btn--ghost btn--sm" type="button" data-action="reopen" data-id="${esc(job.id)}">Volver a cola</button>`);
    }
    buttons.push(`<button class="btn btn--ghost btn--sm" type="button" data-action="open-note" data-id="${esc(job.id)}">Nota / No contesta</button>`);

    if (MODE === "admin") {
      if (job.estado !== "descartado" && !isDone) {
        buttons.push(`<button class="btn btn--danger btn--sm" type="button" data-action="discard" data-id="${esc(job.id)}">Descartar</button>`);
      }
      buttons.push(`<button class="btn btn--danger btn--sm" type="button" data-action="delete" data-id="${esc(job.id)}">Eliminar</button>`);
    }

    return `
      <article class="job-card" data-job-id="${esc(job.id)}">
        <div class="job-card__top">
          <div class="badges">${posBadge}${statusBadge}${travelBadge}</div>
          <span class="job-id">${esc(job.id)}</span>
        </div>
        <h3 class="job-card__name">${esc(job.nombre)}</h3>
        <p class="job-card__service">
          ${esc(qty > 1 ? qty + "× " : "")}${esc(job.servicio_label)}
          ${price > 0 ? ` · <span class="job-card__price">${esc(clp(price))}</span>` : ""}
        </p>
        <p class="job-meta">
          <span><strong>Sector:</strong> ${esc(job.sector)}${job.direccion ? " — " + esc(job.direccion) : ""}</span>
          <span><strong>Teléfono:</strong> ${esc(job.telefono)}</span>
        </p>
        ${job.notas_admin ? `<p class="job-note"><strong>Detalle filtro:</strong> ${esc(job.notas_admin)}</p>` : ""}
        ${job.notas_tecnico ? `<p class="job-note job-note--tech"><strong>Nota técnico:</strong> ${esc(job.notas_tecnico)}</p>` : ""}
        ${commissionHtml}
        <div class="job-actions">${buttons.join("")}</div>
        ${renderInlinePanel(job)}
      </article>
    `;
  };

  const renderAdmin = () => {
    const m = adminState.metrics || {};
    const setTxt = (id, v) => {
      const el = document.getElementById(id);
      if (el) el.textContent = v;
    };
    setTxt("m-en-cola", m.en_cola || 0);
    setTxt("m-agendados", m.agendados || 0);
    setTxt("m-por-cobrar", clp(m.monto_por_cobrar || 0));
    setTxt("m-pendientes-count", `${m.instalados_pendientes_cobro || 0} instalaciones`);
    setTxt("m-cobrado", clp(m.monto_cobrado_total || 0));

    setTxt("tab-c-en_cola", m.en_cola || 0);
    setTxt("tab-c-agendado", m.agendados || 0);
    setTxt("tab-c-instalado", m.instalados || 0);
    setTxt("tab-c-descartado", m.descartados || 0);

    const urlInput = document.getElementById("tech-url-input");
    const waLink = document.getElementById("btn-wa-link");
    if (urlInput && adminState.tech_url) urlInput.value = adminState.tech_url;
    if (waLink && adminState.tech_url) {
      const msg = "Hola, aquí tienes el link en vivo con la cola de clientes listos (ordenados desde el que lleva más tiempo esperando): " + adminState.tech_url;
      waLink.href = "https://wa.me/?text=" + encodeURIComponent(msg);
    }

    const commBar = document.getElementById("commission-bar");
    const commSum = document.getElementById("commission-summary");
    if (commBar && commSum) {
      commBar.hidden = currentTab !== "instalado";
      commSum.textContent = `${m.instalados_pendientes_cobro || 0} instalaciones pendientes por cobrar (${clp(m.monto_por_cobrar || 0)}).`;
    }

    let items = adminState.jobs.filter((j) => j.estado === currentTab);
    if (currentTab === "instalado") {
      items.sort((a, b) => Number(b.completed_at || b.updated_at) - Number(a.completed_at || a.updated_at));
    }

    const listEl = document.getElementById("jobs-list");
    const emptyEl = document.getElementById("jobs-empty");
    if (listEl && emptyEl) {
      listEl.innerHTML = items.map((j, i) => renderJobCard(j, i)).join("");
      emptyEl.hidden = items.length > 0;
    }

    const leadsPanel = document.getElementById("web-leads-panel");
    const leadsList = document.getElementById("web-leads-list");
    const leadsCount = document.getElementById("web-leads-count");
    const leads = adminState.web_leads || [];
    if (leadsPanel && leadsList && leadsCount) {
      leadsPanel.hidden = leads.length === 0;
      leadsCount.textContent = leads.length;
      leadsList.innerHTML = leads
        .map(
          (l, idx) => `
          <div class="lead-row">
            <div class="lead-row__info">
              <strong>${esc(l.nombre)}</strong> · ${esc(l.telefono)}<br>
              <span>${esc(l.servicio)} — ${esc(l.comuna)}${l.capacidad_btu ? " (" + esc(l.capacidad_btu) + " BTU)" : ""}</span>
            </div>
            <button class="btn btn--primary btn--sm" type="button" data-action="import-lead" data-lead-idx="${idx}">Pasar al formulario</button>
          </div>`
        )
        .join("");
    }
  };

  const renderTech = () => {
    const setTxt = (id, v) => {
      const el = document.getElementById(id);
      if (el) el.textContent = v;
    };
    setTxt("tab-c-en_cola", techState.en_cola.length);
    setTxt("tab-c-agendado", techState.agendados.length);
    setTxt("tab-c-instalado", techState.instalados.length);

    const map = {
      en_cola: techState.en_cola,
      agendado: techState.agendados,
      instalado: techState.instalados
    };
    const items = map[currentTab] || [];
    const listEl = document.getElementById("jobs-list");
    const emptyEl = document.getElementById("jobs-empty");
    if (listEl && emptyEl) {
      listEl.innerHTML = items.map((j, i) => renderJobCard(j, i)).join("");
      emptyEl.hidden = items.length > 0;
    }
  };

  const loadData = async () => {
    try {
      if (MODE === "admin") {
        const data = await apiGet({ action: "list" });
        adminState = data;
        renderAdmin();
      } else {
        const data = await apiGet({ action: "tech_list", t: cfg.token });
        techState = {
          en_cola: data.en_cola || [],
          agendados: data.agendados || [],
          instalados: data.instalados || []
        };
        renderTech();
      }
    } catch (err) {
      toast(err.message || "Error al actualizar.");
    }
  };

  const syncAdminFormPricing = () => {
    const keyEl = document.getElementById("f-servicio-key");
    const qtyEl = document.getElementById("f-cantidad");
    const nearbyEl = document.getElementById("f-nearby");
    const priceEl = document.getElementById("f-precio");
    const comEl = document.getElementById("f-comision");
    if (!keyEl || !qtyEl || !nearbyEl || !priceEl || !comEl) return;

    const catalog = cfg.catalog || {};
    const item = catalog[keyEl.value] || {};
    const qty = Math.max(1, Number(qtyEl.value) || 1);
    const travel = nearbyEl.checked ? Number(cfg.travelFeeNearby || 15000) : 0;
    const basePrice = Number(item.price || 0);
    priceEl.value = basePrice > 0 ? basePrice * qty + travel : travel;
    comEl.value = item.is_installation ? Number(cfg.defaultCommission || 20000) * qty : 0;

    document.querySelectorAll(".pack-chip").forEach((btn) => {
      btn.classList.toggle("is-selected", btn.getAttribute("data-pack") === keyEl.value);
    });
  };

  const bindAdminEvents = () => {
    document.getElementById("btn-logout")?.addEventListener("click", async () => {
      await fetch("auth.php?action=logout", { method: "POST", credentials: "same-origin" });
      window.location.href = "index.php";
    });

    document.getElementById("btn-copy-link")?.addEventListener("click", () => {
      copyText(adminState.tech_url || "", "Link copiado. Envíalo a tu técnico.");
    });

    document.getElementById("btn-rotate-link")?.addEventListener("click", async () => {
      if (!window.confirm("¿Generar un nuevo link? El link anterior dejará de funcionar de inmediato.")) return;
      try {
        const res = await apiPost({ action: "regenerate_token" });
        adminState.tech_url = res.tech_url;
        renderAdmin();
        toast("Link actualizado.");
      } catch (err) {
        toast(err.message);
      }
    });

    document.querySelectorAll(".pack-chip").forEach((btn) => {
      btn.addEventListener("click", () => {
        const keyEl = document.getElementById("f-servicio-key");
        if (keyEl) {
          keyEl.value = btn.getAttribute("data-pack");
          syncAdminFormPricing();
        }
      });
    });

    ["f-servicio-key", "f-cantidad", "f-nearby"].forEach((id) => {
      document.getElementById(id)?.addEventListener("change", syncAdminFormPricing);
      document.getElementById(id)?.addEventListener("input", syncAdminFormPricing);
    });

    document.getElementById("job-form")?.addEventListener("submit", async (e) => {
      e.preventDefault();
      const btn = document.getElementById("btn-save-job");
      const key = document.getElementById("f-servicio-key").value;
      const nearby = document.getElementById("f-nearby").checked;
      const cat = (cfg.catalog && cfg.catalog[key]) || {};
      const payload = {
        action: "create",
        source_key: document.getElementById("f-source-key").value,
        nombre: document.getElementById("f-nombre").value.trim(),
        telefono: document.getElementById("f-telefono").value.trim(),
        sector: document.getElementById("f-sector").value.trim() || "Copiapó",
        direccion: document.getElementById("f-direccion").value.trim(),
        servicio_key: key,
        servicio_label: cat.label || key,
        cantidad: Number(document.getElementById("f-cantidad").value) || 1,
        traslado: nearby ? Number(cfg.travelFeeNearby || 15000) : 0,
        precio_cliente: Number(document.getElementById("f-precio").value) || 0,
        comision: Number(document.getElementById("f-comision").value) || 0,
        notas_admin: document.getElementById("f-notas").value.trim()
      };
      if (btn) btn.disabled = true;
      try {
        await apiPost(payload);
        e.target.reset();
        document.getElementById("f-source-key").value = "";
        document.getElementById("f-sector").value = "Copiapó";
        document.getElementById("f-servicio-key").value = "split_12000";
        document.getElementById("f-cantidad").value = "1";
        syncAdminFormPricing();
        currentTab = "en_cola";
        updateActiveTabUI();
        await loadData();
        toast("Cliente agregado a la cola FIFO.");
      } catch (err) {
        toast(err.message);
      } finally {
        if (btn) btn.disabled = false;
      }
    });

    document.getElementById("btn-copy-settlement")?.addEventListener("click", () => {
      const pending = adminState.jobs.filter(
        (j) => j.estado === "instalado" && !j.comision_pagada && Number(j.comision || 0) > 0
      );
      if (!pending.length) {
        toast("No hay comisiones pendientes por cobrar.");
        return;
      }
      const total = pending.reduce((sum, j) => sum + Number(j.comision || 0), 0);
      const lines = ["Resumen de comisiones pendientes (Aire Copiapó):"];
      pending.forEach((j) => {
        lines.push(`- ${j.nombre} (${j.sector}) · ${j.servicio_label}: ${clp(j.comision)}`);
      });
      lines.push(`Total por cobrar: ${clp(total)}`);
      copyText(lines.join("\n"), "Resumen de comisiones copiado.");
    });

    document.getElementById("btn-settle-all")?.addEventListener("click", async () => {
      const count = adminState.metrics?.instalados_pendientes_cobro || 0;
      if (!count) {
        toast("No hay comisiones pendientes.");
        return;
      }
      if (!window.confirm(`¿Marcar las ${count} instalaciones pendientes como cobradas?`)) return;
      try {
        const res = await apiPost({ action: "settle_all_completed" });
        await loadData();
        toast(`Marcadas ${res.settled_count} instalaciones (${clp(res.settled_amount)}) como cobradas.`);
      } catch (err) {
        toast(err.message);
      }
    });
  };

  const updateActiveTabUI = () => {
    document.querySelectorAll(".tabs__btn").forEach((btn) => {
      btn.classList.toggle("is-active", btn.getAttribute("data-tab") === currentTab);
    });
  };

  document.addEventListener("click", async (event) => {
    const tabBtn = event.target.closest(".tabs__btn");
    if (tabBtn) {
      currentTab = tabBtn.getAttribute("data-tab");
      openPanelJobId = null;
      openPanelKind = null;
      updateActiveTabUI();
      if (MODE === "admin") renderAdmin();
      else renderTech();
      return;
    }

    const actBtn = event.target.closest("[data-action]");
    if (!actBtn) return;
    const action = actBtn.getAttribute("data-action");
    const id = actBtn.getAttribute("data-id") || "";

    if (action === "close-panel") {
      openPanelJobId = null;
      openPanelKind = null;
      if (MODE === "admin") renderAdmin();
      else renderTech();
      return;
    }

    if (action === "open-schedule" || action === "open-note") {
      openPanelJobId = id;
      openPanelKind = action === "open-schedule" ? "schedule" : "note";
      if (MODE === "admin") renderAdmin();
      else renderTech();
      return;
    }

    if (action === "import-lead") {
      const idx = Number(actBtn.getAttribute("data-lead-idx"));
      const lead = adminState.web_leads[idx];
      if (!lead) return;
      document.getElementById("f-source-key").value = lead.source_key || "";
      document.getElementById("f-nombre").value = lead.nombre || "";
      document.getElementById("f-telefono").value = lead.telefono || "";
      document.getElementById("f-sector").value = lead.comuna || "Copiapó";
      document.getElementById("f-notas").value = lead.mensaje || "";
      const comLow = (lead.comuna || "").toLowerCase();
      document.getElementById("f-nearby").checked =
        comLow.includes("tierra amarilla") || comLow.includes("san pedro") || comLow.includes("piedra colgada");
      const servLow = (lead.servicio || "").toLowerCase();
      const keyEl = document.getElementById("f-servicio-key");
      if (servLow.includes("mant")) keyEl.value = "mantencion";
      else if (servLow.includes("solo")) keyEl.value = "solo_instalacion";
      else if (lead.capacidad_btu === "9000") keyEl.value = "split_9000";
      else if (lead.capacidad_btu === "18000") keyEl.value = "split_18000";
      else keyEl.value = "split_12000";
      syncAdminFormPricing();
      const addCard = document.querySelector(".add-card");
      if (addCard) {
        addCard.open = true;
        addCard.scrollIntoView({ behavior: "smooth", block: "start" });
      }
      toast("Datos cargados en el formulario.");
      return;
    }

    const updateAction = MODE === "admin" ? "update" : "tech_update";

    try {
      if (action === "save-schedule") {
        const panel = actBtn.closest("[data-panel-for]");
        const scheduled = panel?.querySelector('[data-field="scheduled_for"]')?.value.trim() || "";
        const note = panel?.querySelector('[data-field="notas_tecnico"]')?.value.trim() || "";
        await apiPost({ action: updateAction, id, estado: "agendado", scheduled_for: scheduled, notas_tecnico: note });
        openPanelJobId = null;
        await loadData();
        toast("Cliente movido a Agendados.");
      } else if (action === "save-note") {
        const panel = actBtn.closest("[data-panel-for]");
        const note = panel?.querySelector('[data-field="notas_tecnico"]')?.value.trim() || "";
        await apiPost({ action: updateAction, id, notas_tecnico: note });
        openPanelJobId = null;
        await loadData();
        toast("Nota guardada.");
      } else if (action === "mark-done") {
        if (!window.confirm("¿Confirmas que la instalación quedó hecha?")) return;
        await apiPost({ action: updateAction, id, estado: "instalado" });
        await loadData();
        toast("¡Excelente! Trabajo marcado como realizado.");
      } else if (action === "reopen" && MODE === "admin") {
        await apiPost({ action: "update", id, estado: "en_cola" });
        await loadData();
        toast("Cliente devuelto a la cola.");
      } else if (action === "discard" && MODE === "admin") {
        await apiPost({ action: "update", id, estado: "descartado" });
        await loadData();
        toast("Cliente movido a descartados.");
      } else if (action === "toggle-paid" && MODE === "admin") {
        const paid = actBtn.getAttribute("data-paid") === "1";
        await apiPost({ action: "update", id, comision_pagada: paid });
        await loadData();
        toast(paid ? "Comisión marcada como cobrada." : "Comisión marcada como pendiente.");
      } else if (action === "delete" && MODE === "admin") {
        if (!window.confirm("¿Eliminar este registro definitivamente?")) return;
        await apiPost({ action: "delete", id });
        await loadData();
        toast("Registro eliminado.");
      }
    } catch (err) {
      toast(err.message);
    }
  });

  document.getElementById("btn-refresh")?.addEventListener("click", () => {
    loadData().then(() => toast("Lista actualizada."));
  });

  if (MODE === "admin") {
    bindAdminEvents();
  }
  loadData();

  // Actualizar etiquetas de espera cada 60s sin recargar la página.
  window.setInterval(() => {
    if (MODE === "admin") renderAdmin();
    else renderTech();
  }, 60000);
})();
