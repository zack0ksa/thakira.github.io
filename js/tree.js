// خريطة الشجرة: تفاعل المربعات + تحريك وتكبير
(() => {
    const DELAY = 600; // مدة التأشير قبل ما يكبر المربع (ميلي ثانية)

    // ---- المربعات ----
    document.querySelectorAll(".node").forEach(node => {
        let timer;
        node.addEventListener("mouseenter", () => { timer = setTimeout(() => node.classList.add("open"), DELAY); });
        node.addEventListener("mouseleave", () => { clearTimeout(timer); node.classList.remove("open"); });
        node.addEventListener("click", () => node.classList.toggle("open"));
        node.addEventListener("keydown", e => { if (e.key === "Enter") node.classList.toggle("open"); });
    });

    // ---- الخريطة: تحريك وتكبير ----
    const vp = document.getElementById("vp");
    const cv = document.getElementById("canvas");
    if (vp) {
        let scale = 1, x = 0, y = 0, dragged = false;
        const MIN = 0.2, MAX = 2.5;
        const KEEP = 80; // أقل جزء (بالبكسل) يبقى من الشجرة ظاهر في الإطار
        const apply = () => {
            const r = vp.getBoundingClientRect();
            const w = cv.offsetWidth * scale, h = cv.offsetHeight * scale;
            x = Math.min(r.width - KEEP, Math.max(KEEP - w, x));
            y = Math.min(r.height - KEEP, Math.max(KEEP - h, y));
            cv.style.transform = `translate(${x}px, ${y}px) scale(${scale})`;
        };

        function zoomAt(factor, cx, cy) {
            const ns = Math.min(MAX, Math.max(MIN, scale * factor));
            const k = ns / scale;
            x = cx - (cx - x) * k;
            y = cy - (cy - y) * k;
            scale = ns;
            apply();
        }
        function fit() {
            const r = vp.getBoundingClientRect();
            scale = Math.min(1, (r.width - 24) / cv.offsetWidth, (r.height - 24) / cv.offsetHeight);
            x = (r.width - cv.offsetWidth * scale) / 2;
            y = 12;
            apply();
        }
        const center = () => { const r = vp.getBoundingClientRect(); return [r.width / 2, r.height / 2]; };
        document.getElementById("zin").onclick = () => zoomAt(1.25, ...center());
        document.getElementById("zout").onclick = () => zoomAt(0.8, ...center());
        document.getElementById("zfit").onclick = fit;

        // عجلة الماوس: Ctrl/القرص = تكبير، بدونها = تحريك
        vp.addEventListener("wheel", e => {
            e.preventDefault();
            const r = vp.getBoundingClientRect();
            if (e.ctrlKey || e.metaKey) {
                zoomAt(Math.exp(-e.deltaY * 0.01), e.clientX - r.left, e.clientY - r.top);
            } else {
                x -= e.deltaX; y -= e.deltaY; apply();
            }
        }, { passive: false });

        // سحب بإصبع أو ماوس، وقرص بإصبعين
        const pts = new Map();
        let startDist = 0, moved = 0;
        vp.addEventListener("pointerdown", e => {
            pts.set(e.pointerId, { x: e.clientX, y: e.clientY });
            dragged = false; moved = 0;
            if (pts.size === 2) { const [a, b] = [...pts.values()]; startDist = Math.hypot(a.x - b.x, a.y - b.y); }
        });
        window.addEventListener("pointermove", e => {
            const p = pts.get(e.pointerId);
            if (!p) return;
            if (pts.size === 1) {
                const dx = e.clientX - p.x, dy = e.clientY - p.y;
                moved += Math.abs(dx) + Math.abs(dy);
                if (moved > 6) { dragged = true; x += dx; y += dy; apply(); }
            } else if (pts.size === 2) {
                pts.set(e.pointerId, { x: e.clientX, y: e.clientY });
                const [a, b] = [...pts.values()];
                const d = Math.hypot(a.x - b.x, a.y - b.y);
                const r = vp.getBoundingClientRect();
                if (startDist) zoomAt(d / startDist, (a.x + b.x) / 2 - r.left, (a.y + b.y) / 2 - r.top);
                startDist = d; dragged = true;
                return;
            }
            pts.set(e.pointerId, { x: e.clientX, y: e.clientY });
        });
        const end = e => { pts.delete(e.pointerId); startDist = 0; };
        window.addEventListener("pointerup", end);
        window.addEventListener("pointercancel", end);

        // بعد السحب ما نعتبره ضغطة على المربع
        vp.addEventListener("click", e => { if (dragged) { e.stopPropagation(); e.preventDefault(); dragged = false; } }, true);

        window.addEventListener("load", fit);
    }
})();