"use strict";
document.addEventListener("DOMContentLoaded", () => {
  const form = document.querySelector("#layout-form");
  if (!form) return;
  const t = (k) => (window.CMS_T ? window.CMS_T(k) : k);
  const contentDir =
    document.body.dataset.contentDir || document.documentElement.dir;
  const read = (id) => JSON.parse(document.getElementById(id).value);
  let payload;
  const fallback = read("layout-fallback"),
    pages = read("layout-pages"),
    preset = read("layout-preset");
  try {
    payload = read("layout-data");
    if (
      payload.schema !== 1 ||
      !payload.header ||
      !payload.footer ||
      !payload.topbar ||
      !payload.sidebar ||
      !payload.main
    )
      throw Error();
  } catch (e) {
    payload = fallback;
  }
  const get = (path) => path.split(".").reduce((a, k) => a[k], payload);
  const set = (path, value) => {
    const a = path.split(".");
    const k = a.pop();
    a.reduce((o, x) => o[x], payload)[k] = value;
  };
  const dirty = () =>
    form.dispatchEvent(new Event("change", { bubbles: true }));
  const el = (name, cls = "", text = "") => {
    const x = document.createElement(name);
    if (cls) x.className = cls;
    if (name === "i") x.setAttribute("aria-hidden", "true");
    if (text) x.textContent = text;
    return x;
  };
  const iconBtn = (icon, title, fn) => {
    const b = el("button", "btn btn-sm btn-icon btn-outline-secondary icon-control");
    b.type = "button";
    b.title = title;
    b.setAttribute("aria-label", title);
    b.append(el("i", "ti ti-" + icon));
    b.addEventListener("click", fn);
    return b;
  };
  const uuid = () =>
    crypto.randomUUID
      ? crypto.randomUUID()
      : ([1e7] + -1e3 + -4e3 + -8e3 + -1e11).replace(/[018]/g, (c) =>
          (
            c ^
            (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (c / 4)))
          ).toString(16),
        );
  const allSort = [],
    openGroups = new Map();
  const editable = !document.querySelector("#layout-fields").disabled;
  function targetEditor(row) {
    const grid = el("div", "target-editor");
    const type = el("select", "form-select");
    type.setAttribute("aria-label", t("نوع مقصد"));
    [
      ["", t("بدون مقصد")],
      ["home", t("صفحه اصلی")],
      ["page", t("صفحه سایت")],
      ["external", t("پیوند بیرونی")],
    ].forEach(([v, l]) => {
      const o = el("option", "", l);
      o.value = v;
      type.append(o);
    });
    const dst = typeof row.target === "string" ? row.target : "";
    type.value =
      dst === "home"
        ? "home"
        : dst.startsWith("page:")
          ? "page"
          : dst
            ? "external"
            : "";
    const page = el("select", "form-select");
    page.setAttribute("aria-label", t("انتخاب صفحه"));
    const empty = el("option", "", t("انتخاب صفحه"));
    empty.value = "";
    page.append(empty);
    pages.forEach((p) => {
      const o = el(
        "option",
        "",
        p.title + (p.published_slug ? "" : t(" (پیش نویس)")),
      );
      o.value = "page:" + p.id;
      page.append(o);
    });
    if (dst.startsWith("page:") && !pages.some((p) => "page:" + p.id === dst)) {
      const o = el("option", "", t("صفحه انتخاب شده"));
      o.value = dst;
      page.append(o);
    }
    page.value = dst.startsWith("page:") ? dst : "";
    const external = el("input", "form-control ltr");
    external.type = "text";
    external.placeholder = "https://...";
    external.setAttribute("aria-label", t("آدرس بیرونی"));
    external.value = type.value === "external" ? dst : "";
    const render = () => {
      page.hidden = type.value !== "page";
      external.hidden = type.value !== "external";
    };
    type.addEventListener("change", () => {
      row.target =
        type.value === "home"
          ? "home"
          : type.value === "page"
            ? page.value
            : type.value === "external"
              ? external.value
              : "";
      render();
      dirty();
    });
    page.addEventListener("change", () => {
      row.target = page.value;
      dirty();
    });
    external.addEventListener("input", () => {
      row.target = external.value.trim();
    });
    grid.append(type, page, external);
    render();
    return grid;
  }
  function renderList(host, arr, limit, nested, isChild = false) {
    if (!Array.isArray(arr)) throw Error("bad list");
    host.replaceChildren();
    arr.forEach((row, index) => {
      const card = el("div", "card card-sm menu-row");
      card.dataset.id = row.id;
      const line = el("div", "menu-row-main");
      const handle = el("span", "drag-handle");
      handle.title = t("جابجایی با کشیدن");
      handle.append(el("i", "ti ti-grip-vertical"));
      const label = el("input", "form-control");
      label.type = "text";
      label.dir = contentDir;
      label.lang = document.body.dataset.contentLang;
      label.maxLength = 80;
      label.placeholder = t("عنوان پیوند");
      label.setAttribute("aria-label", t("عنوان پیوند"));
      label.value = row.label ?? "";
      label.addEventListener("input", () => (row.label = label.value));
      const actions = el("div", "menu-row-actions");
      const move = (direction) => {
        const n = index + direction;
        if (n < 0 || n >= arr.length) return;
        [arr[index], arr[n]] = [arr[n], arr[index]];
        dirty();
        renderAllLists();
      };
      const up = iconBtn("chevron-up", t("انتقال به بالا"), () => move(-1));
      up.disabled = index === 0;
      const down = iconBtn("chevron-down", t("انتقال به پایین"), () => move(1));
      down.disabled = index === arr.length - 1;
      const remove = iconBtn("trash", t("حذف پیوند"), () => {
        arr.splice(index, 1);
        dirty();
        renderAllLists();
      });
      actions.append(up, down, remove);
      line.append(handle, label, targetEditor(row), actions);
      card.append(line);
      if (isChild) {
        const group = el("input", "form-control submenu-group");
        group.type = "text";
        group.maxLength = 60;
        group.dir = contentDir;
        group.lang = document.body.dataset.contentLang;
        group.placeholder = t("عنوان گروه زیرمنو (اختیاری)");
        group.setAttribute("aria-label", t("عنوان گروه زیرمنو (اختیاری)"));
        group.value = row.group ?? "";
        group.addEventListener("input", () => (row.group = group.value));
        const groupField = el("div", "submenu-group-field");
        group.id = "submenu-group-" + row.id;
        const groupLabel = el(
          "label",
          "form-label submenu-group-label",
          t("گروه زیرمنو"),
        );
        groupLabel.htmlFor = group.id;
        groupField.append(el("i", "ti ti-folder-open"), groupLabel, group);
        card.append(groupField);
      }
      if (nested) {
        if (!Array.isArray(row.children)) row.children = [];
        const wrap = el("div", "list-group menu-children");
        const heading = el(
          "div",
          "d-flex align-items-center justify-content-between gap-2",
        );
        if (!openGroups.has(row.id)) openGroups.set(row.id, index === 0);
        const toggle = el(
          "button",
          "btn btn-sm btn-outline-secondary",
          t("زیرمنوها (") + row.children.length + ")",
        );
        toggle.type = "button";
        toggle.setAttribute("data-bs-toggle", "collapse");
        toggle.setAttribute("data-bs-target", "#children-" + row.id);
        toggle.setAttribute("aria-expanded", String(openGroups.get(row.id)));
        toggle.setAttribute("aria-controls", "children-" + row.id);
        heading.append(toggle);
        const add = el(
          "button",
          "btn btn-sm btn-outline-primary",
          t("افزودن زیرمنو"),
        );
        add.type = "button";
        add.disabled = row.children.length >= 20;
        add.addEventListener("click", () => {
          row.children.push({ id: uuid(), label: "", target: "", group: "" });
          openGroups.set(row.id, true);
          dirty();
          renderAllLists();
        });
        heading.append(add);
        const box = el(
          "div",
          "collapse" + (openGroups.get(row.id) ? " show" : ""),
        );
        box.id = "children-" + row.id;
        box.addEventListener("shown.bs.collapse", () =>
          openGroups.set(row.id, true),
        );
        box.addEventListener("hidden.bs.collapse", () =>
          openGroups.set(row.id, false),
        );
        const children = el("div", "link-list");
        box.append(children);
        wrap.append(heading, box);
        card.append(wrap);
        renderList(children, row.children, 20, false, true);
      }
      host.append(card);
    });
    if (!arr.length)
      host.append(el("div", "empty-links", t("پیوندی تعریف نشده است.")));
    if (window.Sortable && editable && arr.length > 1) {
      allSort.push(
        Sortable.create(host, {
          animation: 150,
          handle: ".drag-handle",
          draggable: ">.menu-row",
          ghostClass: "sortable-ghost",
          onEnd(evt) {
            if (evt.oldDraggableIndex === evt.newDraggableIndex) return;
            const [m] = arr.splice(evt.oldDraggableIndex, 1);
            arr.splice(evt.newDraggableIndex, 0, m);
            dirty();
            setTimeout(renderAllLists, 0);
          },
        }),
      );
    }
  }
  function renderAllLists() {
    while (allSort.length) allSort.pop().destroy();
    document.querySelectorAll("[data-list]").forEach((section) => {
      const arr = get(section.dataset.list),
        limit = Number(section.dataset.limit),
        nested = section.dataset.nested === "1";
      const add = section.querySelector(".add-link");
      add.disabled = arr.length >= limit;
      add.onclick = () => {
        arr.push({
          id: uuid(),
          label: "",
          target: "",
          ...(nested ? { children: [] } : {}),
        });
        dirty();
        renderAllLists();
      };
      renderList(section.querySelector(".link-list"), arr, limit, nested);
    });
    const cta = document.getElementById("cta-editor");
    cta.replaceChildren();
    const l = el("input", "form-control");
    l.dir = contentDir;
    l.lang = document.body.dataset.contentLang;
    l.placeholder = t("عنوان دکمه");
    l.setAttribute("aria-label", t("عنوان دکمه"));
    l.value = payload.header.cta.label;
    l.addEventListener("input", () => (payload.header.cta.label = l.value));
    const c = el("div", "cta-fields");
    c.append(l, targetEditor(payload.header.cta));
    cta.append(c);
    for (const [id, path] of [
      ["search-editor", "header.search"],
      ["language-editor", "topbar.language"],
    ])
      document.getElementById(id).replaceChildren(targetEditor(get(path)));
  }
  const logo = document.querySelector("#logo"),
    logoPreview = document.querySelector("#logo-preview");
  function refreshLogo() {
    const id = payload.header.logo || "";
    logoPreview.hidden = !id;
    if (id) logoPreview.src = logoPreview.dataset.base + encodeURIComponent(id);
    else logoPreview.removeAttribute("src");
  }
  function hydrate() {
    document.querySelectorAll("[data-bind]").forEach((i) => {
      const v = get(i.dataset.bind);
      if (["text", "textarea"].includes(i.type)) {
        i.dir = contentDir;
        i.lang = document.body.dataset.contentLang;
      }
      if (i.type === "checkbox") i.checked = Boolean(v);
      else i.value = v ?? "";
      i.oninput = () =>
        set(i.dataset.bind, i.type === "checkbox" ? i.checked : i.value);
      i.onchange = i.oninput;
    });
    renderAllLists();
    refreshLogo();
  }
  try {
    hydrate();
  } catch (e) {
    payload = structuredClone(fallback);
    hydrate();
  }
  document.getElementById("remove-logo").onclick = () => {
    payload.header.logo = "";
    logo.value = "";
    refreshLogo();
    dirty();
  };
  logo.addEventListener("change", () => {
    const f = logo.files[0];
    if (!f) return;
    const fr = new FileReader();
    fr.onload = () => {
      logoPreview.src = fr.result;
      logoPreview.hidden = false;
    };
    if (f.size <= 2097152) fr.readAsDataURL(f);
  });
  const presetBtn = document.getElementById("load-preset");
  if (presetBtn)
    presetBtn.onclick = () => {
      payload = structuredClone(preset);
      logo.value = "";
      hydrate();
      dirty();
    };
  const save = document.querySelector("#save-layout");
  if (save) save.disabled = false;
  form.addEventListener("submit", (e) => {
    document.getElementById("layout-payload").value = JSON.stringify(payload);
  });
});
