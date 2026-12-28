"use strict";
document.addEventListener("DOMContentLoaded", () => {
  const form = document.querySelector("#theme-form");
  if (!form) return;
  const sample = document.querySelector("#theme-sample");
  const colors = {
    primary_color: "#003087",
    accent_color: "#C9A227",
    surface_color: "#FFFFFF",
    background_color: "#F8FAFC",
    text_color: "#0F172A",
    muted_color: "#475569",
    border_color: "#E2E8F0",
    footer_color: "#FFFFFF",
  };
  const map = {
    primary_color: "primary",
    accent_color: "accent",
    surface_color: "surface",
    background_color: "bg",
    text_color: "text",
    muted_color: "muted",
    border_color: "border",
    footer_color: "footer",
  };
  const lum = (s) => {
    const v = [1, 3, 5]
      .map((i) => parseInt(s.slice(i, i + 2), 16) / 255)
      .map((c) => (c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4));
    return v[0] * 0.2126 + v[1] * 0.7152 + v[2] * 0.0722;
  };
  const ratio = (a, b) =>
    (Math.max(lum(a), lum(b)) + 0.05) / (Math.min(lum(a), lum(b)) + 0.05);
  const t = (k) => (window.CMS_T ? window.CMS_T(k) : k);
  const update = () => {
    const v = {};
    for (const k in colors) {
      v[k] = document.getElementById(k).value;
      sample.style.setProperty("--sample-" + map[k], v[k]);
      document.querySelector('[data-color-output="' + k + '"]').value =
        v[k].toUpperCase();
    }
    for (const k of ["primary", "accent", "footer"])
      sample.style.setProperty(
        "--sample-" + k + "-fg",
        ratio("#ffffff", v[k + "_color"]) >= 4.5 ? "#fff" : "#000",
      );
    if (ratio(v.text_color, v.footer_color) >= 4.5)
      sample.style.setProperty("--sample-footer-fg", v.text_color);
    const f = document.getElementById("public_font").value;
    sample.style.fontFamily = {
      vazirmatn: "Vazirmatn, Noto Sans, sans-serif",
      noto: "Noto Sans Arabic, Noto Sans, sans-serif",
      system: "system-ui, sans-serif",
      auto:
        document.body.dataset.contentDir === "ltr"
          ? "Noto Sans, Noto Sans Arabic, sans-serif"
          : "Vazirmatn, Noto Sans Arabic, sans-serif",
    }[f];
    sample.style.fontSize = {
      compact: "13px",
      standard: "14px",
      large: "16px",
    }[document.getElementById("type_scale").value];
    const r = Math.min(
      ...["text_color", "muted_color"].flatMap((k) =>
        ["surface_color", "background_color"].map((b) => ratio(v[k], v[b])),
      ),
    );
    const report = document.getElementById("contrast-report");
    report.className = "alert";
    report.dataset.tone = r >= 4.5 ? "success" : "danger";
    report.textContent =
      t(r >= 4.5 ? "کنتراست متن قابل قبول است." : "کنتراست متن ناکافی است.") +
      " " +
      r.toFixed(2) +
      ":1";
  };
  form.addEventListener("input", update);
  form.addEventListener("change", update);
  document.getElementById("theme-defaults").addEventListener("click", () => {
    for (const k in colors) document.getElementById(k).value = colors[k];
    update();
  });
  update();
});
