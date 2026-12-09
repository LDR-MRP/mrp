<?php headerAdmin($data);
?>
<style>
    /* =====================================================================
       Inventario de unidades PT — estilos del módulo (prefijo iu-)
       Usa solo variables del tema (--vz-*) para funcionar en claro y oscuro.
       ===================================================================== */
    .iu-wrap { --iu-radius: .75rem; --iu-muted: var(--vz-secondary-color, #878a99); }
    .iu-wrap .tnum { font-variant-numeric: tabular-nums; }

    /* ---------- Encabezado ---------- */
    .iu-head { display: flex; flex-wrap: wrap; gap: 1rem; align-items: flex-end; justify-content: space-between; margin-bottom: 1.25rem; }
    .iu-crumb { font-size: .72rem; text-transform: uppercase; letter-spacing: .08em; color: var(--iu-muted); margin-bottom: .2rem; }
    .iu-head h4 { font-size: 1.35rem; font-weight: 600; margin: 0; }
    .iu-meta { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem .9rem; margin-top: .4rem; font-size: .8rem; color: var(--iu-muted); }
    .iu-live { display: inline-flex; align-items: center; gap: .4rem; }
    .iu-live::before { content: ""; width: 8px; height: 8px; border-radius: 50%; background: rgb(var(--vz-success-rgb)); box-shadow: 0 0 0 3px rgba(var(--vz-success-rgb), .18); }
    .iu-live.err::before { background: rgb(var(--vz-danger-rgb)); box-shadow: 0 0 0 3px rgba(var(--vz-danger-rgb), .18); }
    .iu-actions { display: flex; flex-wrap: wrap; gap: .5rem; }
    .iu-actions .btn { display: inline-flex; align-items: center; gap: .35rem; }
    .iu-spin { animation: iuSpin .8s linear infinite; display: inline-block; }

    /* ---------- KPIs ---------- */
    .iu-kpi { position: relative; height: 100%; padding: 1.1rem 1.2rem; border: 1px solid var(--vz-border-color); border-radius: var(--iu-radius);
              background: var(--vz-card-bg); box-shadow: 0 1px 2px rgba(56, 65, 74, .06); overflow: hidden; transition: box-shadow .2s, transform .2s; }
    .iu-kpi:hover { box-shadow: 0 6px 18px rgba(56, 65, 74, .10); transform: translateY(-1px); }
    .iu-kpi::after { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 3px; background: rgb(var(--iu-acc)); opacity: .9; }
    .iu-kpi .top { display: flex; justify-content: space-between; align-items: flex-start; gap: .75rem; }
    .iu-kpi .lbl { font-size: .72rem; font-weight: 500; text-transform: uppercase; letter-spacing: .06em; color: var(--iu-muted); }
    .iu-kpi .val { font-size: 1.85rem; font-weight: 600; line-height: 1.1; margin-top: .35rem; font-variant-numeric: tabular-nums; color: var(--vz-heading-color, inherit); }
    .iu-kpi .sub { font-size: .78rem; color: var(--iu-muted); margin-top: .3rem; min-height: 1.1rem; }
    .iu-ico { flex-shrink: 0; width: 42px; height: 42px; border-radius: .6rem; display: grid; place-items: center; font-size: 1.3rem;
              color: rgb(var(--iu-acc)); background: rgba(var(--iu-acc), .12); }
    .iu-acc-primary { --iu-acc: var(--vz-primary-rgb); }
    .iu-acc-success { --iu-acc: var(--vz-success-rgb); }
    .iu-acc-warning { --iu-acc: var(--vz-warning-rgb); }
    .iu-acc-info    { --iu-acc: var(--vz-info-rgb); }
    .iu-chips { display: flex; flex-wrap: wrap; gap: .3rem; margin-top: .55rem; }
    .iu-chip { display: inline-flex; gap: .3rem; align-items: center; padding: .12rem .5rem; border-radius: 1rem;
               background: var(--vz-light); font-size: .74rem; white-space: nowrap; }
    .iu-chip b { font-weight: 600; font-variant-numeric: tabular-nums; }
    .iu-stack { display: flex; height: 10px; border-radius: 5px; overflow: hidden; background: var(--vz-light); margin: .8rem 0 .6rem; gap: 2px; }
    .iu-stack span { display: block; height: 100%; transition: width .4s ease; }
    .iu-leg { display: flex; flex-wrap: wrap; gap: .2rem .35rem; }
    .iu-leg button { display: inline-flex; align-items: center; gap: .3rem; border: 0; background: transparent; padding: .1rem .35rem; border-radius: .35rem;
                     font-size: .72rem; color: inherit; cursor: pointer; }
    .iu-leg button:hover { background: var(--vz-light); }
    .iu-leg button.on { background: rgba(var(--vz-primary-rgb), .12); color: rgb(var(--vz-primary-rgb)); }
    .iu-leg i { display: inline-block; width: 8px; height: 8px; border-radius: 2px; }
    .iu-leg b { font-weight: 600; font-variant-numeric: tabular-nums; }

    /* ---------- Tarjeta principal y barra de herramientas ---------- */
    .iu-card { border: 1px solid var(--vz-border-color); border-radius: var(--iu-radius); background: var(--vz-card-bg);
               box-shadow: 0 1px 2px rgba(56, 65, 74, .06); margin-bottom: 1.5rem; }
    .iu-bar { display: flex; flex-wrap: wrap; gap: .75rem 1rem; align-items: center; padding: 1rem 1.25rem; border-bottom: 1px solid var(--vz-border-color); }
    .iu-tabs { display: inline-flex; padding: 3px; gap: 2px; border-radius: .6rem; background: var(--vz-light); }
    .iu-tab { display: inline-flex; align-items: center; gap: .4rem; border: 0; background: transparent; color: var(--iu-muted);
              padding: .4rem .8rem; border-radius: .45rem; font-size: .82rem; font-weight: 500; cursor: pointer; transition: background .15s, color .15s; }
    .iu-tab:hover { color: var(--vz-body-color); }
    .iu-tab.on { background: var(--vz-card-bg); color: rgb(var(--vz-primary-rgb)); box-shadow: 0 1px 3px rgba(0, 0, 0, .12); }
    .iu-tab i { font-size: 1rem; }
    .iu-tab .n { font-size: .68rem; font-weight: 600; padding: 0 .4rem; border-radius: 1rem; background: rgba(var(--vz-primary-rgb), .1);
                 color: rgb(var(--vz-primary-rgb)); font-variant-numeric: tabular-nums; }
    .iu-tab:not(.on) .n { background: var(--vz-border-color); color: var(--iu-muted); }
    .iu-busca { position: relative; flex: 1 1 260px; max-width: 380px; }
    .iu-busca input { padding-left: 2.1rem; padding-right: 2.2rem; border-radius: .5rem; }
    .iu-busca input::-webkit-search-cancel-button { -webkit-appearance: none; display: none; }
    .iu-busca > i { position: absolute; left: .7rem; top: 50%; transform: translateY(-50%); color: var(--iu-muted); pointer-events: none; }
    .iu-busca .kbd { position: absolute; right: .55rem; top: 50%; transform: translateY(-50%); font-size: .68rem; padding: .02rem .35rem;
                     border: 1px solid var(--vz-border-color); border-radius: .3rem; color: var(--iu-muted); pointer-events: none; }
    .iu-busca .clr { position: absolute; right: .35rem; top: 50%; transform: translateY(-50%); border: 0; background: transparent; color: var(--iu-muted);
                     width: 26px; height: 26px; border-radius: 50%; display: none; }
    .iu-busca .clr:hover { background: var(--vz-light); }
    .iu-busca.lleno .clr { display: grid; place-items: center; }
    .iu-busca.lleno .kbd { display: none; }
    .iu-resumen { margin-left: auto; font-size: .8rem; color: var(--iu-muted); white-space: nowrap; }
    .iu-resumen b { color: var(--vz-body-color); font-variant-numeric: tabular-nums; }

    /* ---------- Filtros ---------- */
    .iu-filtros { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1.2fr) minmax(0, 1.4fr); gap: 1rem 1.5rem; padding: 1rem 1.25rem;
                  border-bottom: 1px solid var(--vz-border-color); background: rgba(var(--vz-primary-rgb), .015); }
    .iu-fgrupo > .lbl { display: block; font-size: .68rem; font-weight: 600; text-transform: uppercase; letter-spacing: .07em; color: var(--iu-muted); margin-bottom: .45rem; }
    .iu-fopts { display: flex; flex-wrap: wrap; gap: .35rem; }
    .iu-selects { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .5rem; }
    .iu-selects label { display: block; font-size: .68rem; color: var(--iu-muted); margin-bottom: .2rem; }
    .iu-toggle { display: inline-flex; align-items: center; gap: .35rem; border: 1px solid var(--vz-border-color); background: var(--vz-card-bg);
                 color: var(--vz-body-color); border-radius: 2rem; padding: .22rem .7rem; font-size: .78rem; line-height: 1.45; cursor: pointer;
                 transition: border-color .15s, background .15s, color .15s; }
    .iu-toggle:hover { border-color: rgba(var(--vz-primary-rgb), .6); }
    .iu-toggle.on { background: rgb(var(--vz-primary-rgb)); border-color: rgb(var(--vz-primary-rgb)); color: #fff; }
    .iu-toggle.vacio:not(.on) { opacity: .45; }
    .iu-toggle .n { font-size: .7rem; opacity: .7; font-variant-numeric: tabular-nums; }
    .iu-toggle .sw { width: 8px; height: 8px; border-radius: 50%; }
    .iu-toggle.on .sw { box-shadow: 0 0 0 2px rgba(255, 255, 255, .8); }

    .iu-activos { display: flex; flex-wrap: wrap; gap: .4rem; align-items: center; padding: .65rem 1.25rem; border-bottom: 1px solid var(--vz-border-color);
                  font-size: .78rem; }
    .iu-activos .tit { color: var(--iu-muted); margin-right: .25rem; }
    .iu-pill { display: inline-flex; align-items: center; gap: .3rem; padding: .15rem .25rem .15rem .6rem; border-radius: 2rem;
               background: rgba(var(--vz-primary-rgb), .1); color: rgb(var(--vz-primary-rgb)); font-weight: 500; }
    .iu-pill small { opacity: .75; font-weight: 400; }
    .iu-pill button { border: 0; background: transparent; color: inherit; width: 18px; height: 18px; border-radius: 50%; display: grid; place-items: center; padding: 0; }
    .iu-pill button:hover { background: rgba(var(--vz-primary-rgb), .18); }

    .iu-body { padding: 1.25rem; }
    .iu-panel { animation: iuFade .25s ease; }
    /* Vista Salidas */
    .iu-sal-bar { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem 1rem; margin: .25rem 0 1rem; }
    .iu-sit { display: inline-flex; align-items: center; gap: .3rem; font-size: .72rem; font-weight: 600; padding: .12rem .5rem; border-radius: 1rem; white-space: nowrap; }
    .iu-sit.salio { background: rgba(var(--vz-danger-rgb), .12); color: rgb(var(--vz-danger-rgb)); }
    .iu-sit.almacen { background: rgba(var(--vz-warning-rgb), .15); color: rgb(var(--vz-warning-rgb)); }
    .iu-sit.pendiente { background: rgba(var(--vz-secondary-rgb), .12); color: var(--iu-muted); }

    /* ---------- Vista: matriz por unidad ---------- */
    .iu-mbar { display: flex; flex-wrap: wrap; gap: .5rem 1rem; align-items: center; justify-content: space-between; margin-bottom: .75rem; }
    .iu-mbar .btn-link { font-size: .78rem; padding: 0; text-decoration: none; }
    .iu-heat { display: inline-flex; align-items: center; gap: .4rem; font-size: .72rem; color: var(--iu-muted); }
    .iu-heat span { display: inline-flex; gap: 2px; }
    .iu-heat span i { width: 16px; height: 10px; border-radius: 2px; display: block; }
    .iu-scroll { overflow: auto; max-height: calc(100vh - 220px); min-height: 280px; border: 1px solid var(--vz-border-color); border-radius: .6rem; }
    .iu-matriz { width: 100%; border-collapse: separate; border-spacing: 0; font-size: .82rem; }
    .iu-matriz th, .iu-matriz td { padding: .5rem .65rem; border-bottom: 1px solid var(--vz-border-color); white-space: nowrap; }
    .iu-matriz thead th { position: sticky; z-index: 3; background: var(--vz-light); font-size: .68rem; font-weight: 600; text-transform: uppercase;
                          letter-spacing: .05em; color: var(--iu-muted); transition: color .12s, background .12s; }
    .iu-matriz thead tr.plantas th { top: 0; height: 32px; text-align: center; color: var(--vz-body-color); border-bottom: 0; }
    .iu-matriz thead tr.cols th { top: 32px; border-bottom: 2px solid var(--vz-border-color); }
    .iu-matriz thead th.pl { border-left: 1px solid var(--vz-border-color); }
    .iu-matriz thead th.hl { color: rgb(var(--vz-primary-rgb)); background: rgba(var(--vz-primary-rgb), .12); }
    .iu-matriz .num { text-align: right; font-variant-numeric: tabular-nums; min-width: 66px; }
    .iu-matriz .ini-pl { border-left: 1px solid var(--vz-border-color); }
    .iu-matriz .col-mod { position: sticky; left: 0; z-index: 2; background: var(--vz-card-bg); min-width: 280px; max-width: 360px; white-space: normal;
                          box-shadow: 1px 0 0 var(--vz-border-color); }
    .iu-matriz thead .col-mod { z-index: 4; background: var(--vz-light); text-align: left; }
    .iu-matriz .col-tot { font-weight: 600; background: rgba(var(--vz-primary-rgb), .06); }
    .iu-matriz tr.sub td { background: var(--vz-light); font-weight: 600; cursor: pointer; user-select: none; }
    .iu-matriz tr.sub td.col-mod { background: var(--vz-light); box-shadow: inset 3px 0 0 var(--iu-sc), 1px 0 0 var(--vz-border-color); }
    .iu-matriz tr.sub .caret { display: inline-grid; place-items: center; width: 18px; height: 18px; margin-right: .3rem; border-radius: .25rem;
                               transition: transform .15s; color: var(--iu-muted); }
    .iu-matriz tr.sub:hover .caret { background: var(--vz-border-color); }
    .iu-matriz tr.sub.cerrado .caret { transform: rotate(-90deg); }
    .iu-matriz tr.sub .cnt { font-weight: 400; font-size: .72rem; color: var(--iu-muted); margin-left: .35rem; }
    .iu-matriz tr.fila td.col-mod { padding-left: 2rem; cursor: pointer; }
    .iu-matriz tr.fila:hover td { background-color: rgba(var(--vz-primary-rgb), .045); }
    .iu-matriz tr.fila:hover td.col-mod { background: var(--vz-card-bg); }
    .iu-matriz tr.fila:hover .iu-mod-nom { color: rgb(var(--vz-primary-rgb)); }
    .iu-matriz td.cel { cursor: pointer; position: relative; }
    .iu-matriz td.cel:hover { box-shadow: inset 0 0 0 2px rgba(var(--vz-primary-rgb), .7); color: rgb(var(--vz-primary-rgb)); font-weight: 600; }
    .iu-matriz .cero { color: var(--iu-muted); opacity: .35; }
    .iu-matriz tfoot td { position: sticky; bottom: 0; z-index: 2; background: var(--vz-light); font-weight: 700; border-top: 2px solid var(--vz-border-color); border-bottom: 0; }
    .iu-matriz tfoot td.col-mod { z-index: 3; background: var(--vz-light); }
    .iu-mod-nom { font-weight: 500; transition: color .12s; }
    .iu-mod-cve { display: block; font-size: .7rem; color: var(--iu-muted); margin-top: .1rem; }
    .iu-anio { display: inline-block; padding: .02rem .4rem; margin-left: .4rem; border-radius: .3rem; font-size: .68rem; font-weight: 600;
               background: rgba(var(--vz-primary-rgb), .1); color: rgb(var(--vz-primary-rgb)); vertical-align: middle; font-variant-numeric: tabular-nums; }
    .iu-color { display: inline-flex; align-items: center; gap: .3rem; margin-left: .4rem; font-size: .72rem; color: var(--iu-muted); }
    .iu-dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; border: 1px solid rgba(0, 0, 0, .25); vertical-align: middle; flex-shrink: 0; }
    .iu-hint { display: flex; flex-wrap: wrap; gap: .35rem 1.25rem; margin-top: .75rem; font-size: .75rem; color: var(--iu-muted); }
    .iu-hint i { color: rgb(var(--vz-primary-rgb)); margin-right: .2rem; }

    /* ---------- Vista: por almacén ---------- */
    .iu-planta-tit { display: flex; align-items: center; gap: .6rem; margin: .25rem 0 .75rem; font-size: .75rem; font-weight: 600;
                     text-transform: uppercase; letter-spacing: .07em; color: var(--iu-muted); }
    .iu-planta-tit::after { content: ""; flex: 1; height: 1px; background: var(--vz-border-color); }
    .iu-planta-tit .n { font-weight: 500; letter-spacing: 0; text-transform: none; }
    .iu-alm { height: 100%; display: flex; flex-direction: column; border: 1px solid var(--vz-border-color); border-radius: .65rem;
              background: var(--vz-card-bg); overflow: hidden; transition: box-shadow .2s, border-color .2s; }
    .iu-alm:hover { box-shadow: 0 6px 18px rgba(56, 65, 74, .10); border-color: rgba(var(--vz-primary-rgb), .35); }
    .iu-alm-head { padding: .95rem 1.05rem .8rem; border-bottom: 1px solid var(--vz-border-color); }
    .iu-alm-head .r1 { display: flex; justify-content: space-between; align-items: flex-start; gap: .75rem; }
    .iu-alm-head .cve { font-weight: 600; font-size: .92rem; }
    .iu-alm-head .desc { font-size: .74rem; color: var(--iu-muted); }
    .iu-alm-head .tot { font-size: 1.6rem; font-weight: 600; line-height: 1; font-variant-numeric: tabular-nums; text-align: right; }
    .iu-alm-head .tot small { display: block; font-size: .66rem; font-weight: 400; color: var(--iu-muted); margin-top: .2rem; }
    .iu-share { display: flex; align-items: center; gap: .5rem; margin-top: .65rem; font-size: .7rem; color: var(--iu-muted); }
    .iu-share .trk { flex: 1; height: 5px; border-radius: 3px; background: var(--vz-light); overflow: hidden; }
    .iu-share .trk span { display: block; height: 100%; background: rgb(var(--vz-primary-rgb)); border-radius: 3px; }
    .iu-alm-list { list-style: none; margin: 0; padding: .35rem 0; max-height: 320px; overflow-y: auto; flex: 1; }
    .iu-alm-list li { display: grid; grid-template-columns: 1fr auto; gap: .2rem .75rem; padding: .45rem 1.05rem; cursor: pointer; font-size: .8rem; }
    .iu-alm-list li:hover { background: rgba(var(--vz-primary-rgb), .05); }
    .iu-alm-list li:hover .m { color: rgb(var(--vz-primary-rgb)); }
    .iu-alm-list .bar { grid-column: 1 / -1; height: 4px; border-radius: 2px; background: var(--vz-light); overflow: hidden; }
    .iu-alm-list .bar span { display: block; height: 100%; border-radius: 2px; }
    .iu-alm-list .n { font-weight: 600; font-variant-numeric: tabular-nums; }
    .iu-alm-list .subl { font-size: .66rem; color: var(--iu-muted); margin-left: .35rem; text-transform: uppercase; letter-spacing: .03em; }

    /* ---------- Vista: listado ---------- */
    #tListado thead th { font-size: .7rem; font-weight: 600; text-transform: uppercase; letter-spacing: .05em; color: var(--iu-muted); background: var(--vz-light); white-space: nowrap; }
    #tListado td { font-size: .8rem; white-space: nowrap; }
    .iu-vin { font-family: var(--vz-font-monospace, SFMono-Regular, Menlo, Consolas, monospace); font-weight: 600; letter-spacing: .02em; }
    .iu-copy { border: 0; background: transparent; color: var(--iu-muted); padding: 0 .25rem; margin-left: .2rem; border-radius: .25rem; opacity: 0; transition: opacity .12s; }
    tr:hover .iu-copy { opacity: 1; }
    .iu-copy:hover { color: rgb(var(--vz-primary-rgb)); background: rgba(var(--vz-primary-rgb), .1); }
    .iu-sub-tag { display: inline-flex; align-items: center; gap: .35rem; font-size: .72rem; font-weight: 600; }

    /* ---------- Panel de detalle ---------- */
    #iuDetalle { width: min(880px, 100vw); }
    #iuDetalle .offcanvas-header { padding: 1.1rem 1.35rem; }
    #iuDetalle .eyebrow { font-size: .68rem; text-transform: uppercase; letter-spacing: .08em; color: var(--iu-muted); }
    .iu-dstats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .65rem; margin-bottom: 1rem; }
    .iu-dstat { padding: .7rem .85rem; border: 1px solid var(--vz-border-color); border-radius: .55rem; }
    .iu-dstat .l { font-size: .68rem; text-transform: uppercase; letter-spacing: .05em; color: var(--iu-muted); }
    .iu-dstat .v { font-size: 1.35rem; font-weight: 600; font-variant-numeric: tabular-nums; line-height: 1.2; }
    .iu-dgrupo { margin-bottom: .75rem; }
    .iu-dgrupo .l { font-size: .68rem; text-transform: uppercase; letter-spacing: .05em; color: var(--iu-muted); margin-bottom: .3rem; }
    .iu-dtools { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; margin: 1rem 0 .6rem; }
    .iu-dtools .iu-busca { max-width: none; }
    .iu-dtabla { border: 1px solid var(--vz-border-color); border-radius: .55rem; overflow: auto; max-height: calc(100vh - 380px); }
    .iu-dtabla table { font-size: .78rem; margin: 0; }
    .iu-dtabla thead th { position: sticky; top: 0; z-index: 1; background: var(--vz-light); font-size: .68rem; text-transform: uppercase; letter-spacing: .05em;
                          color: var(--iu-muted); font-weight: 600; white-space: nowrap; }
    .iu-dtabla td { white-space: nowrap; }

    /* ---------- Estados ---------- */
    .iu-vacio { padding: 3.5rem 1rem; text-align: center; color: var(--iu-muted); }
    .iu-vacio .ico { width: 56px; height: 56px; margin: 0 auto .75rem; border-radius: 50%; display: grid; place-items: center; font-size: 1.6rem;
                     background: var(--vz-light); }
    .iu-vacio h6 { color: var(--vz-body-color); margin-bottom: .25rem; }
    .iu-skel { display: block; border-radius: .35rem; background: linear-gradient(90deg, var(--vz-light) 25%, var(--vz-border-color) 37%, var(--vz-light) 63%);
               background-size: 400% 100%; animation: iuShimmer 1.4s ease infinite; }
    .iu-toast { position: fixed; left: 50%; bottom: 1.5rem; z-index: 1090; transform: translate(-50%, 1rem); opacity: 0; pointer-events: none;
                padding: .55rem 1rem; border-radius: .5rem; background: #212529; color: #fff; font-size: .82rem; box-shadow: 0 8px 24px rgba(0, 0, 0, .2);
                transition: opacity .2s, transform .2s; }
    .iu-toast.on { opacity: 1; transform: translate(-50%, 0); }
    .iu-oculto { position: absolute; left: -99999px; top: 0; }
    .iu-nota { display: flex; gap: .5rem; align-items: flex-start; margin-top: 1.25rem; padding-top: .9rem; border-top: 1px dashed var(--vz-border-color);
               font-size: .75rem; color: var(--iu-muted); }

    @keyframes iuFade { from { opacity: 0; transform: translateY(4px); } to { opacity: 1; transform: none; } }
    @keyframes iuShimmer { 0% { background-position: 100% 50%; } 100% { background-position: 0 50%; } }
    @keyframes iuSpin { to { transform: rotate(360deg); } }
    @media (prefers-reduced-motion: reduce) {
        .iu-wrap *, .iu-toast { animation: none !important; transition: none !important; }
    }
    @media (max-width: 1199.98px) {
        .iu-filtros { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
        .iu-filtros .iu-fgrupo.sel { grid-column: 1 / -1; }
    }
    @media (max-width: 767.98px) {
        .iu-filtros { grid-template-columns: minmax(0, 1fr); }
        .iu-selects, .iu-selects-2 { grid-template-columns: minmax(0, 1fr); }
        .iu-tab .txt { display: none; }
        .iu-resumen { margin-left: 0; width: 100%; }
        .iu-fbar .iu-busca { max-width: none; flex-basis: 100%; }
        .iu-fbtn .k { display: none; }
        #wrapPorColor { margin-left: 0 !important; }
        .iu-busca { max-width: none; }
        .iu-busca .kbd { display: none; }
        .iu-matriz .col-mod { min-width: 190px; }
        .iu-dstats { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .4rem; }
        .iu-bar, .iu-filtros, .iu-activos, .iu-body { padding-left: 1rem; padding-right: 1rem; }
    }
    /* ---- Rediseño: indicadores simples ---- */
    .iu-k { display: flex; gap: .85rem; align-items: center; height: 100%; padding: .95rem 1.1rem; border: 1px solid var(--vz-border-color);
            border-radius: var(--iu-radius); background: var(--vz-card-bg); box-shadow: 0 1px 2px rgba(56, 65, 74, .06); }
    .iu-k-ico { flex-shrink: 0; width: 44px; height: 44px; border-radius: .65rem; display: grid; place-items: center; font-size: 1.35rem; }
    .iu-k-ico.p { background: rgba(var(--vz-primary-rgb), .1); color: rgb(var(--vz-primary-rgb)); }
    .iu-k-ico.w { background: rgba(var(--vz-warning-rgb), .14); color: rgb(var(--vz-warning-rgb)); }
    .iu-k-ico.s { background: rgba(var(--vz-success-rgb), .12); color: rgb(var(--vz-success-rgb)); }
    .iu-k-ico.i { background: rgba(var(--vz-info-rgb), .12); color: rgb(var(--vz-info-rgb)); }
    .iu-k-lbl { font-size: .78rem; color: var(--iu-muted); }
    .iu-k-val { font-size: 1.6rem; font-weight: 600; line-height: 1.15; font-variant-numeric: tabular-nums; }
    .iu-k-sub { font-size: .74rem; color: var(--iu-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .min-w-0 { min-width: 0; }

    /* ---- Rediseño: barra de filtros con desplegables ---- */
    .iu-fbar { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; padding: .85rem 1.25rem; border-bottom: 1px solid var(--vz-border-color); }
    .iu-fbar .iu-busca { flex: 1 1 240px; max-width: 320px; }
    .iu-fbtn { display: inline-flex; align-items: center; gap: .35rem; height: 32px; padding: 0 .7rem; border: 1px solid var(--vz-border-color);
               border-radius: .5rem; background: var(--vz-card-bg); color: var(--vz-body-color); font-size: .8rem; white-space: nowrap;
               transition: border-color .15s, background .15s; max-width: 280px; }
    .iu-fbtn:hover { border-color: rgba(var(--vz-primary-rgb), .55); }
    .iu-fbtn > i:first-child { color: var(--iu-muted); }
    .iu-fbtn .k { color: var(--iu-muted); }
    .iu-fbtn .v { font-weight: 600; overflow: hidden; text-overflow: ellipsis; }
    .iu-fbtn .car { color: var(--iu-muted); }
    .iu-fbtn.activo { border-color: rgb(var(--vz-primary-rgb)); background: rgba(var(--vz-primary-rgb), .07); }
    .iu-fbtn.activo .v, .iu-fbtn.activo > i:first-child { color: rgb(var(--vz-primary-rgb)); }
    .iu-fmenu { min-width: 260px; border-radius: .65rem; overflow: hidden; box-shadow: 0 12px 32px rgba(0, 0, 0, .15); }
    .iu-fmenu-tit { padding: .6rem .9rem .3rem; font-size: .68rem; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; color: var(--iu-muted); }
    .iu-fmenu-tit .btn-link { font-size: .75rem; text-transform: none; letter-spacing: 0; text-decoration: none; }
    .iu-fmenu-list { max-height: 320px; overflow-y: auto; padding-bottom: .35rem; }
    .iu-opt { display: flex; align-items: center; gap: .6rem; width: 100%; padding: .45rem .9rem; border: 0; background: transparent; color: var(--vz-body-color);
              font-size: .82rem; text-align: left; }
    .iu-opt:hover { background: rgba(var(--vz-primary-rgb), .06); }
    .iu-opt .ck { flex-shrink: 0; width: 16px; height: 16px; border: 1.5px solid var(--vz-border-color); border-radius: .25rem; display: grid; place-items: center;
                  font-size: .7rem; color: #fff; }
    .iu-opt.radio .ck { border-radius: 50%; }
    .iu-opt.on .ck { background: rgb(var(--vz-primary-rgb)); border-color: rgb(var(--vz-primary-rgb)); }
    .iu-opt.on .ck::after { content: "\2713"; font-weight: 700; line-height: 1; }
    .iu-opt.radio.on .ck::after { content: ""; width: 6px; height: 6px; border-radius: 50%; background: #fff; }
    .iu-opt.on .nm { font-weight: 600; }
    .iu-opt .nm { flex: 1; min-width: 0; }
    .iu-opt .nm small { display: block; font-size: .7rem; font-weight: 400; color: var(--iu-muted); }
    .iu-opt .n { font-size: .74rem; color: var(--iu-muted); font-variant-numeric: tabular-nums; }
    .iu-opt.vacio { opacity: .5; }
    .iu-opt:disabled { opacity: .45; cursor: not-allowed; }
    .iu-opt .sw { width: 10px; height: 10px; border-radius: 3px; flex-shrink: 0; }
    #fAlmPresets { border-bottom: 1px solid var(--vz-border-color); padding-bottom: .35rem; }

    /* ---- Selector de almacenes (multi) ---- */
    .iu-selects-2 { grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr); }
    .iu-toggle i { font-size: .9rem; }
    .iu-toggle:disabled { opacity: .45; cursor: not-allowed; }
    .iu-almsel .form-select { cursor: pointer; }
    .iu-almmenu { width: min(420px, 92vw); }
    .iu-almmenu-top { padding: .75rem .85rem .55rem; border-bottom: 1px solid var(--vz-border-color); }
    .iu-almmenu-acc { display: flex; flex-wrap: wrap; gap: .2rem .9rem; margin-top: .5rem; font-size: .76rem; }
    .iu-almmenu-acc .btn-link { font-size: .76rem; text-decoration: none; }
    .iu-almmenu-list { max-height: 300px; overflow-y: auto; padding: .25rem 0; }
    .iu-almmenu-foot { display: flex; justify-content: space-between; align-items: center; gap: .5rem; padding: .55rem .85rem; border-top: 1px solid var(--vz-border-color);
                       background: var(--vz-light); font-size: .78rem; }
    .iu-almg { padding: .15rem 0 .35rem; }
    .iu-almg + .iu-almg { border-top: 1px dashed var(--vz-border-color); }
    .iu-almrow { display: flex; align-items: center; gap: .55rem; padding: .35rem .85rem; cursor: pointer; margin: 0; font-size: .8rem; }
    .iu-almrow:hover { background: rgba(var(--vz-primary-rgb), .05); }
    .iu-almrow .form-check-input { margin: 0; flex-shrink: 0; cursor: pointer; }
    .iu-almrow.pl { font-weight: 600; font-size: .74rem; text-transform: uppercase; letter-spacing: .05em; color: var(--iu-muted); }
    .iu-almrow.al { padding-left: 2rem; }
    .iu-almrow .nm { flex: 1; min-width: 0; }
    .iu-almrow .nm small { display: block; font-size: .7rem; color: var(--iu-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .iu-almrow .n { font-variant-numeric: tabular-nums; font-weight: 600; font-size: .76rem; }
    .iu-almrow .n.cero { color: var(--iu-muted); opacity: .5; font-weight: 400; }
    .iu-badge { font-size: .62rem; font-weight: 600; padding: .05rem .35rem; border-radius: .25rem; letter-spacing: .02em; }
    .iu-badge.pt { background: rgba(var(--vz-success-rgb), .14); color: rgb(var(--vz-success-rgb)); }
    .iu-badge.fa { background: rgba(var(--vz-info-rgb), .14); color: rgb(var(--vz-info-rgb)); }

    /* ---- Modal Generar reporte ---- */
    .iu-rep-paso { font-size: .68rem; font-weight: 600; text-transform: uppercase; letter-spacing: .07em; color: var(--vz-secondary-color, #878a99); margin-bottom: .45rem; }
    .iu-rep-op { display: flex; gap: .75rem; height: 100%; padding: .85rem 1rem; border: 1px solid var(--vz-border-color); border-radius: .6rem; cursor: pointer;
                 transition: border-color .15s, box-shadow .15s, background .15s; margin: 0; }
    .iu-rep-op:hover { border-color: rgba(var(--vz-primary-rgb), .5); }
    .iu-rep-op .ico { flex-shrink: 0; width: 38px; height: 38px; border-radius: .5rem; display: grid; place-items: center; font-size: 1.2rem;
                      background: var(--vz-light); color: var(--vz-secondary-color, #878a99); }
    .iu-rep-op b { display: block; font-size: .92rem; }
    .iu-rep-op small { display: block; color: var(--vz-secondary-color, #878a99); font-size: .76rem; line-height: 1.35; margin-top: .15rem; }
    .btn-check:checked + .iu-rep-op { border-color: rgb(var(--vz-primary-rgb)); box-shadow: 0 0 0 2px rgba(var(--vz-primary-rgb), .18); background: rgba(var(--vz-primary-rgb), .03); }
    .btn-check:checked + .iu-rep-op .ico { background: rgb(var(--vz-primary-rgb)); color: #fff; }
    .iu-rep-resumen { padding: .9rem 1rem; border-radius: .6rem; background: var(--vz-light); }
    .iu-rep-stat { padding: .55rem .7rem; border-radius: .5rem; background: var(--vz-card-bg); border: 1px solid var(--vz-border-color); height: 100%; }
    .iu-rep-stat .l { font-size: .66rem; text-transform: uppercase; letter-spacing: .05em; color: var(--vz-secondary-color, #878a99); }
    .iu-rep-stat .v { font-size: 1.25rem; font-weight: 600; font-variant-numeric: tabular-nums; line-height: 1.2; }
    .iu-rep-stat.off { opacity: .45; }
    .iu-rep-stat.off .v { text-decoration: line-through; }
    .iu-rep-tag { display: inline-flex; align-items: center; gap: .25rem; font-size: .74rem; padding: .15rem .55rem; border-radius: 1rem;
                  background: var(--vz-card-bg); border: 1px solid var(--vz-border-color); }
    .iu-rep-tag small { color: var(--vz-secondary-color, #878a99); }

    /* ---- Vista En tránsito (Order delivery plan) ---- */
    .iu-odp-nota { display: flex; gap: .6rem; align-items: flex-start; font-size: .8rem; color: var(--vz-secondary-color);
        background: rgba(212, 98, 42, .07); border: 1px solid rgba(212, 98, 42, .25); border-radius: .5rem; padding: .55rem .8rem; margin-bottom: .75rem; }
    .iu-odp-nota i { color: #d4622a; font-size: 1.1rem; line-height: 1; }
    .iu-odp thead tr.plantas th.pl { background: rgba(212, 98, 42, .12); color: #b14f1f; }
    .iu-odp tr.fila { cursor: pointer; }
    .iu-odp tr.fila.abierta td { background: rgba(212, 98, 42, .06); }
    .iu-odp tr.det td { font-size: .78rem; background: var(--vz-light); border-top: 0; }
    .iu-odp tr.det .ct { font-family: SFMono-Regular, Menlo, Consolas, monospace; font-weight: 600; }
    .iu-odp tr.det .st { display: inline-block; font-size: .7rem; padding: .05rem .45rem; border-radius: 50rem; background: rgba(212, 98, 42, .12); color: #b14f1f; }
    .iu-odp td.col-tot { color: #b14f1f; }
</style>
<div id="contentAjax"></div>
<div class="main-content">
    <div class="page-content">
        <div class="container-fluid iu-wrap">

            <!-- Encabezado -->
            <div class="iu-head">
                <div>
                    <div class="iu-crumb">Inventario · Producto terminado</div>
                    <h4><?= $data['page_title'] ?></h4>
                    <div class="iu-meta">
                        <span class="iu-live" id="iuEstado">Cargando existencia…</span>
                        <span id="iuGenerado"></span>
                    </div>
                </div>
                <div class="iu-actions">
                    <button type="button" class="btn btn-sm btn-light" id="btnRefrescar" title="Volver a consultar la existencia">
                        <i class="ri-refresh-line"></i> Actualizar
                    </button>
                    <button type="button" class="btn btn-sm btn-primary" id="btnGenerarReporte" title="Reporte para Dirección o Finanzas, en Excel o PDF, con los filtros aplicados">
                        <i class="ri-file-chart-line"></i> Generar reporte
                    </button>
                </div>
            </div>

            <!-- Indicadores: siguen a los filtros -->
            <div class="row g-3 mb-3">
                <div class="col-6 col-xl-3">
                    <div class="iu-k">
                        <div class="iu-k-ico p"><i class="ri-motorbike-line"></i></div>
                        <div class="min-w-0">
                            <div class="iu-k-lbl">Unidades en inventario</div>
                            <div class="iu-k-val" id="kUnidades">–</div>
                            <div class="iu-k-sub" id="kUnidadesSub"></div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="iu-k">
                        <div class="iu-k-ico w"><i class="ri-ship-2-line"></i></div>
                        <div class="min-w-0">
                            <div class="iu-k-lbl">Por llegar</div>
                            <div class="iu-k-val" id="kPorLlegar">–</div>
                            <div class="iu-k-sub">Order delivery plan</div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="iu-k">
                        <div class="iu-k-ico s"><i class="ri-stack-line"></i></div>
                        <div class="min-w-0">
                            <div class="iu-k-lbl">Modelos</div>
                            <div class="iu-k-val" id="kModelos">–</div>
                            <div class="iu-k-sub" id="kModelosSub"></div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="iu-k">
                        <div class="iu-k-ico i"><i class="ri-building-2-line"></i></div>
                        <div class="min-w-0">
                            <div class="iu-k-lbl">Almacenes</div>
                            <div class="iu-k-val" id="kAlmacenes">–</div>
                            <div class="iu-k-sub" id="kAlmacenesSub"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="iu-card">
                <!-- Vistas -->
                <div class="iu-bar">
                    <div class="iu-tabs" role="tablist" aria-label="Vista">
                        <button type="button" class="iu-tab" data-vista="unidad" role="tab" title="Cuántas unidades hay de cada modelo en cada almacén">
                            <i class="ri-table-2"></i><span class="txt">Por modelo</span><span class="n" id="nVUnidad">–</span>
                        </button>
                        <button type="button" class="iu-tab" data-vista="almacen" role="tab" title="Qué modelos tiene cada almacén">
                            <i class="ri-building-2-line"></i><span class="txt">Por almacén</span><span class="n" id="nVAlmacen">–</span>
                        </button>
                        <button type="button" class="iu-tab" data-vista="listado" role="tab" title="Un renglón por VIN">
                            <i class="ri-barcode-line"></i><span class="txt">VINs</span><span class="n" id="nVListado">–</span>
                        </button>
                        <button type="button" class="iu-tab" data-vista="transito" role="tab" title="Unidades por llegar (Order delivery plan)">
                            <i class="ri-ship-2-line"></i><span class="txt">Por llegar</span><span class="n" id="nVTransito">–</span>
                        </button>
                        <button type="button" class="iu-tab" data-vista="salidas" role="tab" title="Unidades vendidas, entregadas a proveedor o dadas de baja">
                            <i class="ri-logout-box-r-line"></i><span class="txt">Salidas</span><span class="n" id="nVSalidas">–</span>
                        </button>
                    </div>
                    <div class="iu-resumen" id="iuResumen"></div>
                </div>

                <!-- Filtros: una sola barra -->
                <div class="iu-fbar">
                    <div class="iu-busca" id="wrapBuscar">
                        <i class="ri-search-line"></i>
                        <input type="search" class="form-control form-control-sm" id="fBuscar" placeholder="Buscar modelo, clave o VIN" autocomplete="off">
                        <span class="kbd">/</span>
                        <button type="button" class="clr" id="btnBuscarClr" aria-label="Borrar búsqueda"><i class="ri-close-line"></i></button>
                    </div>

                    <!-- Almacenes -->
                    <div class="dropdown">
                        <button type="button" class="iu-fbtn" id="btnAlmSel" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                            <i class="ri-building-2-line"></i><span class="k">Almacén</span><span class="v" id="almSelTxt">Todos</span><i class="ri-arrow-down-s-line car"></i>
                        </button>
                        <div class="dropdown-menu iu-fmenu iu-almmenu p-0" aria-labelledby="btnAlmSel">
                            <div class="iu-fmenu-tit">Mostrar</div>
                            <div id="fAlmPresets">
                                <button type="button" class="iu-opt radio" data-alm-preset="todos"><span class="ck"></span><span class="nm">Todos los almacenes</span></button>
                                <button type="button" class="iu-opt radio" data-alm-preset="pt"><span class="ck"></span><span class="nm">Solo producto terminado<small>Almacenes marcados como PT en el catálogo</small></span><span class="n" id="nPresetPT"></span></button>
                                <button type="button" class="iu-opt radio" data-alm-preset="fact"><span class="ck"></span><span class="nm">Solo facturables</span><span class="n" id="nPresetFact"></span></button>
                            </div>
                            <div class="iu-fmenu-tit d-flex justify-content-between align-items-center">
                                <span>O elige almacenes</span>
                                <span class="iu-almmenu-acc">
                                    <button type="button" class="btn btn-link btn-sm p-0" data-alm-preset="ninguno">Quitar todos</button>
                                    <button type="button" class="btn btn-link btn-sm p-0" data-alm-preset="conunidades">Con unidades</button>
                                </span>
                            </div>
                            <div class="px-3 pb-2">
                                <div class="iu-busca mw-100">
                                    <i class="ri-search-line"></i>
                                    <input type="search" class="form-control form-control-sm" id="almBuscar" placeholder="Buscar almacén o planta" autocomplete="off">
                                </div>
                            </div>
                            <div class="iu-almmenu-list" id="almLista"></div>
                            <div class="iu-almmenu-foot">
                                <span id="almPie" class="text-muted"></span>
                                <button type="button" class="btn btn-sm btn-primary" data-cerrar-menu>Listo</button>
                            </div>
                        </div>
                    </div>

                    <!-- Sublínea -->
                    <div class="dropdown">
                        <button type="button" class="iu-fbtn" id="btnSub" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                            <i class="ri-price-tag-3-line"></i><span class="k">Sublínea</span><span class="v" id="subTxt">Todas</span><i class="ri-arrow-down-s-line car"></i>
                        </button>
                        <div class="dropdown-menu iu-fmenu p-0">
                            <div class="iu-fmenu-tit d-flex justify-content-between"><span>Sublínea</span><button type="button" class="btn btn-link btn-sm p-0" data-limpiar="subs">Todas</button></div>
                            <div class="iu-fmenu-list" id="fSublineas"></div>
                        </div>
                    </div>

                    <!-- Año -->
                    <div class="dropdown">
                        <button type="button" class="iu-fbtn" id="btnAnio" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                            <i class="ri-calendar-line"></i><span class="k">Año</span><span class="v" id="anioTxt">Todos</span><i class="ri-arrow-down-s-line car"></i>
                        </button>
                        <div class="dropdown-menu iu-fmenu p-0">
                            <div class="iu-fmenu-tit d-flex justify-content-between"><span>Año modelo</span><button type="button" class="btn btn-link btn-sm p-0" data-limpiar="anios">Todos</button></div>
                            <div class="iu-fmenu-list" id="fAnios"></div>
                        </div>
                    </div>

                    <!-- Color -->
                    <div class="dropdown">
                        <button type="button" class="iu-fbtn" id="btnColor" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="ri-palette-line"></i><span class="k">Color</span><span class="v" id="colorTxt">Todos</span><i class="ri-arrow-down-s-line car"></i>
                        </button>
                        <div class="dropdown-menu iu-fmenu p-0">
                            <div class="iu-fmenu-tit">Color</div>
                            <div class="iu-fmenu-list" id="fColorLista"></div>
                        </div>
                    </div>

                    <button type="button" class="btn btn-sm btn-link text-danger text-decoration-none d-none" id="btnLimpiar" data-accion="limpiar">
                        <i class="ri-filter-off-line align-bottom"></i> Limpiar filtros
                    </button>

                    <div class="form-check form-switch mb-0 ms-auto" id="wrapPorColor" title="Un renglón por cada color del modelo">
                        <input class="form-check-input" type="checkbox" id="fPorColor">
                        <label class="form-check-label fs-13" for="fPorColor">Separar por color</label>
                    </div>
                </div>

                <div class="iu-body">
                    <div id="panelUnidad" class="iu-panel">
                        <div class="iu-mbar" id="mBar">
                            <div class="d-flex gap-3">
                                <button type="button" class="btn btn-link" id="btnExpandir"><i class="ri-arrow-down-s-line align-bottom"></i> Expandir todo</button>
                                <button type="button" class="btn btn-link" id="btnContraer"><i class="ri-arrow-right-s-line align-bottom"></i> Contraer todo</button>
                            </div>
                            <div class="iu-heat" title="El fondo de cada celda indica la concentración de unidades">
                                Menos <span id="heatLeg"></span> Más
                            </div>
                        </div>
                        <div class="iu-scroll" id="mScroll">
                            <table class="iu-matriz" id="tMatriz">
                                <tbody>
                                    <tr><td><span class="iu-skel" style="height:14px;width:60%"></span></td></tr>
                                    <tr><td><span class="iu-skel" style="height:14px;width:85%"></span></td></tr>
                                    <tr><td><span class="iu-skel" style="height:14px;width:75%"></span></td></tr>
                                    <tr><td><span class="iu-skel" style="height:14px;width:90%"></span></td></tr>
                                    <tr><td><span class="iu-skel" style="height:14px;width:70%"></span></td></tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="iu-hint">
                            <span><i class="ri-cursor-line"></i>Toca cualquier número o modelo para ver sus VIN</span>
                        </div>
                    </div>
                    <div id="panelTransito" class="iu-panel d-none">
                        <div class="iu-odp-nota">
                            <i class="ri-ship-2-line"></i>
                            <span>Unidades por llegar del <b>Order delivery plan</b>, por mes de carga. Aún no tienen entrada al inventario.
                            Aplican los filtros de sublínea y búsqueda (también por contrato); año, color y almacenes no aplican.</span>
                        </div>
                        <div class="iu-scroll">
                            <table class="iu-matriz iu-odp" id="tTransito"><tbody></tbody></table>
                        </div>
                        <div class="iu-hint">
                            <span><i class="ri-cursor-line"></i>Clic en el modelo: ver sus contratos (contrato, modelo, QTY, ETA y status)</span>
                        </div>
                    </div>
                    <div id="panelSalidas" class="iu-panel d-none">
                        <div class="iu-odp-nota">
                            <i class="ri-logout-box-r-line"></i>
                            <span>Unidades que ya <b>salieron</b> o están <b>facturadas</b>: ventas, salidas a fábrica o a proveedor, devoluciones a proveedor y bajas. Los traspasos entre almacenes no cuentan como salida.
                            Aplican los filtros de sublínea, año y búsqueda (también por factura o distribuidor); color, planta y almacén no aplican.</span>
                        </div>
                        <div class="iu-sal-bar">
                            <div class="iu-fopts" id="fSalSituacion"></div>
                            <div class="iu-fopts" id="fSalTipo"></div>
                            <button type="button" class="btn btn-sm btn-soft-success ms-auto" id="btnSalidasXLSX"><i class="ri-file-excel-2-line align-bottom me-1"></i>Excel</button>
                        </div>
                        <div id="salCargando" class="text-center text-muted py-5 d-none"><span class="spinner-border spinner-border-sm me-1"></span> Cargando salidas…</div>
                        <table id="tSalidas" class="table table-sm table-hover align-middle mb-0" style="width:100%">
                            <thead>
                                <tr>
                                    <th>VIN</th>
                                    <th>Modelo</th>
                                    <th>SKU</th>
                                    <th>Año</th>
                                    <th>Tipo de salida</th>
                                    <th>Situación</th>
                                    <th>Distribuidor / proveedor</th>
                                    <th>Factura</th>
                                    <th>Fecha</th>
                                    <th>Salió de</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                    <div id="panelAlmacen" class="iu-panel d-none"></div>
                    <div id="panelListado" class="iu-panel d-none">
                        <table id="tListado" class="table table-sm table-hover align-middle mb-0" style="width:100%">
                            <thead>
                                <tr>
                                    <th>VIN</th>
                                    <th>Año</th>
                                    <th>Color</th>
                                    <th>Sublínea</th>
                                    <th>Modelo</th>
                                    <th>Clave</th>
                                    <th>Almacén</th>
                                    <th>No. motor</th>
                                    <th>VIN origen</th>
                                    <th>Referencia</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                    <div class="iu-nota">
                        <i class="ri-information-line fs-14"></i>
                        <span>Los indicadores, las vistas y los reportes siempre muestran solo lo que coincide con los filtros.</span>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <!-- Generar reporte -->
    <div class="modal fade" id="iuModalReporte" tabindex="-1" aria-labelledby="iuModalReporteTit" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content iu-rep">
                <div class="modal-header border-bottom">
                    <div>
                        <h5 class="modal-title mb-0" id="iuModalReporteTit"><i class="ri-file-chart-line me-1 text-primary"></i> Generar reporte</h5>
                        <div class="fs-12 text-muted">El reporte se arma con los filtros que tienes aplicados en pantalla.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="iu-rep-paso">1 · Tipo de reporte</div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <input type="radio" class="btn-check" name="repTipo" id="repDireccion" value="direccion">
                            <label class="iu-rep-op" for="repDireccion">
                                <span class="ico"><i class="ri-briefcase-4-line"></i></span>
                                <span>
                                    <b>Dirección</b>
                                    <small>Solo unidades con VIN asignado. Existencias agrupadas (Planta/Montenegro, XIAN, VELCEN). Sin tránsito.</small>
                                </span>
                            </label>
                        </div>
                        <div class="col-md-6">
                            <input type="radio" class="btn-check" name="repTipo" id="repFinanzas" value="finanzas">
                            <label class="iu-rep-op" for="repFinanzas">
                                <span class="ico"><i class="ri-money-dollar-circle-line"></i></span>
                                <span>
                                    <b>Finanzas</b>
                                    <small>Todas las unidades (con VIN, sin VIN y VIN disponibles con almacén), desglosadas por planta y almacén. Tránsito opcional.</small>
                                </span>
                            </label>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-5">
                            <div class="iu-rep-paso">2 · Formato</div>
                            <div class="btn-group w-100" role="group" aria-label="Formato">
                                <input type="radio" class="btn-check" name="repFormato" id="repXLSX" value="xlsx">
                                <label class="btn btn-outline-success btn-sm" for="repXLSX"><i class="ri-file-excel-2-line me-1"></i> Excel</label>
                                <input type="radio" class="btn-check" name="repFormato" id="repPDF" value="pdf">
                                <label class="btn btn-outline-danger btn-sm" for="repPDF"><i class="ri-file-pdf-2-line me-1"></i> PDF</label>
                            </div>
                        </div>
                        <div class="col-md-7" id="repWrapTransito">
                            <div class="iu-rep-paso">3 · Tránsito</div>
                            <div class="form-check form-switch mb-0 mt-1">
                                <input class="form-check-input" type="checkbox" id="repTransito">
                                <label class="form-check-label fs-13" for="repTransito">Incluir unidades por llegar (Order delivery plan)</label>
                            </div>
                            <div class="fs-12 text-warning mt-1 d-none" id="repTransitoAviso"></div>
                        </div>
                    </div>

                    <div class="iu-rep-resumen">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="iu-rep-paso mb-0">Filtros que se aplicarán</span>
                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" data-bs-dismiss="modal"><i class="ri-equalizer-line align-bottom"></i> Cambiar filtros</button>
                        </div>
                        <div id="repFiltros" class="d-flex flex-wrap gap-1 mb-3"></div>
                        <div class="row g-2" id="repStats"></div>
                        <div class="fs-12 text-muted mt-2" id="repNota"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary" id="btnRepDescargar"><i class="ri-download-2-line me-1"></i> Descargar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Detalle de VIN (panel lateral) -->
    <div class="offcanvas offcanvas-end" tabindex="-1" id="iuDetalle" aria-labelledby="iuDetalleTit">
        <div class="offcanvas-header border-bottom align-items-start">
            <div class="me-3">
                <div class="eyebrow" id="iuDetalleEye">Detalle de unidades</div>
                <h5 class="offcanvas-title mb-1" id="iuDetalleTit">Unidades</h5>
                <div class="fs-12 text-muted" id="iuDetalleSub"></div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Cerrar"></button>
        </div>
        <div class="offcanvas-body">
            <div class="iu-dstats">
                <div class="iu-dstat"><div class="l">Unidades</div><div class="v" id="dUnidades">0</div></div>
                <div class="iu-dstat"><div class="l">Almacenes</div><div class="v" id="dAlmacenes">0</div></div>
                <div class="iu-dstat"><div class="l">Colores</div><div class="v" id="dColores">0</div></div>
            </div>
            <div class="iu-dgrupo"><div class="l">Por almacén</div><div class="iu-chips mt-0" id="dPorAlm"></div></div>
            <div class="iu-dgrupo"><div class="l">Por color</div><div class="iu-chips mt-0" id="dPorColor"></div></div>
            <div class="iu-dtools">
                <div class="iu-busca" style="flex:1 1 220px">
                    <i class="ri-search-line"></i>
                    <input type="search" class="form-control form-control-sm" id="dBuscar" placeholder="Filtrar VIN, motor o almacén" autocomplete="off">
                </div>
                <button type="button" class="btn btn-sm btn-light" id="btnDetalleCopiar"><i class="ri-file-copy-line align-bottom"></i> Copiar VINs</button>
                <button type="button" class="btn btn-sm btn-soft-success" id="btnDetalleCSV"><i class="ri-download-2-line align-bottom"></i> CSV</button>
            </div>
            <div class="iu-dtabla">
                <table class="table table-sm table-hover align-middle">
                    <thead>
                        <tr><th>#</th><th>VIN</th><th>Año</th><th>Color</th><th>Almacén</th><th>No. motor</th><th>VIN origen</th></tr>
                    </thead>
                    <tbody id="iuDetalleBody"></tbody>
                </table>
            </div>
            <div class="fs-12 text-muted mt-2" id="dPie"></div>
        </div>
    </div>
    <div class="iu-toast" id="iuToast" role="status" aria-live="polite"></div>
    <div class="iu-oculto" id="iuExport"></div>

    <footer class="footer">
        <div class="container-fluid">
            <div class="row">
                <div class="col-sm-6">
                    <script>
                        document.write(new Date().getFullYear())
                    </script> © LDR.
                </div>
                <div class="col-sm-6">
                    <div class="text-sm-end d-none d-sm-block">LDR Solutions · MRP</div>
                </div>
            </div>
        </div>
    </footer>
</div>
<?php footerAdmin($data); ?>
