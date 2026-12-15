@extends('layouts.app')
@section('titulo', 'Sucesos')

@push('head')
<meta name="theme-color" content="#0A0A0A">
<style>
    [x-cloak] { display: none !important; }
    .inp { background: #000; border: 1px solid #262626; border-radius: .5rem; padding: .4rem .6rem; font-size: .875rem; }
    .inp:focus { outline: none; border-color: #FACC15; }
    .lbl { font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: #a3a3a3; }
</style>
@endpush

@section('contenido')
<div x-data="sucesos()" x-init="iniciar()" x-cloak class="min-h-screen">
    <header class="sticky top-0 z-30 bg-ripper-dark/95 backdrop-blur border-b border-ripper-line">
        <div class="px-4 h-14 flex items-center gap-3">
            <a href="{{ route('panel') }}" class="p-1.5 -ml-1 rounded-lg hover:bg-ripper-card" title="Volver al panel">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            </a>
            <div class="font-black leading-none"><span class="text-ripper">RIPPER</span> GYM
                <div class="text-[10px] font-normal text-neutral-500 mt-0.5">Visor de sucesos</div>
            </div>
            <div class="flex-1"></div>
            <a href="{{ route('panel.socios') }}" class="text-xs text-neutral-400 border border-ripper-line rounded-lg px-2.5 py-1.5 hover:bg-ripper-card">Recepción</a>
        </div>
    </header>

    <main class="max-w-7xl mx-auto p-4 space-y-3">
        {{-- Filtros --}}
        <div class="bg-ripper-card border border-ripper-line rounded-2xl p-3 flex flex-wrap items-end gap-3">
            <div><div class="lbl">Desde</div><input type="date" x-model="f.desde" @change="cargar(1)" class="inp"></div>
            <div><div class="lbl">Hasta</div><input type="date" x-model="f.hasta" @change="cargar(1)" class="inp"></div>
            <div>
                <div class="lbl">Rápido</div>
                <div class="flex gap-1">
                    <button @click="rango(0)" class="inp hover:border-ripper">Hoy</button>
                    <button @click="rango(1)" class="inp hover:border-ripper">Ayer</button>
                    <button @click="rango(7)" class="inp hover:border-ripper">7 días</button>
                    <button @click="rango(30)" class="inp hover:border-ripper">30 días</button>
                </div>
            </div>
            <div>
                <div class="lbl">Usuario</div>
                <select x-model="f.usuario" @change="cargar(1)" class="inp">
                    <option value="">Todos</option>
                    @foreach ($usuarios as $u)
                        <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->rol ?? 'admin' }})</option>
                    @endforeach
                    <option value="gm">Gym-Manager / sistema</option>
                </select>
            </div>
            <div>
                <div class="lbl">Sede</div>
                <select x-model="f.sede" @change="cargar(1)" class="inp">
                    <option value="">Todas</option>
                    @foreach ($sedes as $s)
                        <option value="{{ $s->id }}">{{ $s->nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <div class="lbl">Tipo</div>
                <select x-model="f.categoria" @change="cargar(1)" class="inp">
                    <option value="">Todos</option>
                    @foreach ($categorias as $k => $n)
                        <option value="{{ $k }}">{{ $n }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex-1 min-w-[12rem]">
                <div class="lbl">Buscar</div>
                <input x-model="f.q" @input.debounce.400ms="cargar(1)" placeholder="DNI, nombre, producto, importe…" class="inp w-full">
            </div>
            <a :href="urlCsv()" class="inp hover:border-ripper text-ripper whitespace-nowrap">Descargar Excel (CSV)</a>
        </div>

        <div class="flex items-center gap-3 text-sm text-neutral-400">
            <span x-text="cargando ? 'Cargando…' : total + ' sucesos'"></span>
            <label class="flex items-center gap-1.5 ml-auto"><input type="checkbox" x-model="auto" class="accent-yellow-400"> Actualizar solo</label>
        </div>

        {{-- Lista --}}
        <div class="bg-ripper-card border border-ripper-line rounded-2xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="text-[11px] uppercase text-neutral-500 bg-black/40">
                    <tr>
                        <th class="text-left px-3 py-2 w-36">Fecha y hora</th>
                        <th class="text-left px-2 w-40">Usuario</th>
                        <th class="text-left px-2 w-28">Tipo</th>
                        <th class="text-left px-2">Qué hizo</th>
                        <th class="text-left px-2 w-28 hidden lg:table-cell">Sede</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-ripper-line">
                    <template x-for="x in lista" :key="x.id">
                        <tr class="align-top hover:bg-black/40 cursor-pointer" @click="x._abierto = !x._abierto">
                            <td class="px-3 py-2 tabular-nums whitespace-nowrap">
                                <div x-text="fecha(x.created_at)"></div>
                                <div class="text-[11px] text-neutral-500" x-text="x.created_at.slice(11, 19)"></div>
                            </td>
                            <td class="px-2 py-2">
                                <div class="font-semibold truncate" x-text="x.usuario"></div>
                                <div class="text-[11px] text-neutral-500" x-text="(x.rol || '') + (x.ip ? ' · ' + x.ip : '')"></div>
                            </td>
                            <td class="px-2 py-2">
                                <span class="text-[11px] rounded-full px-2 py-0.5 whitespace-nowrap" :class="colorCat(x.categoria)" x-text="nombreCat(x.categoria)"></span>
                            </td>
                            <td class="px-2 py-2">
                                <div x-text="x.descripcion"></div>
                                <template x-if="x._abierto && x.detalle">
                                    <pre class="mt-2 text-[11px] text-neutral-400 bg-black rounded-lg p-2 whitespace-pre-wrap break-all" x-text="JSON.stringify(x.detalle, null, 2)"></pre>
                                </template>
                            </td>
                            <td class="px-2 py-2 text-neutral-400 hidden lg:table-cell" x-text="x.sede || '—'"></td>
                        </tr>
                    </template>
                </tbody>
            </table>
            <div x-show="!lista.length && !cargando" class="py-10 text-center text-neutral-500">No hay sucesos con esos filtros.</div>
        </div>

        <div x-show="paginas > 1" class="flex items-center justify-center gap-3 text-sm">
            <button @click="cargar(pagina - 1)" :disabled="pagina <= 1" class="inp disabled:opacity-30">← Anteriores</button>
            <span x-text="'Página ' + pagina + ' de ' + paginas"></span>
            <button @click="cargar(pagina + 1)" :disabled="pagina >= paginas" class="inp disabled:opacity-30">Siguientes →</button>
        </div>
    </main>
</div>
@endsection

@push('scripts')
<script>
function sucesos() {
    const iso = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    const CATS = @json($categorias);
    return {
        f: { desde: '', hasta: '', usuario: '', sede: '', categoria: '', q: '' },
        lista: [], pagina: 1, paginas: 1, total: 0, cargando: false, auto: true,

        iniciar() {
            this.rango(7);
            setInterval(() => { if (this.auto && this.pagina === 1 && !document.hidden) this.cargar(1, true); }, 20000);
        },
        rango(dias) {
            const h = new Date(), d = new Date();
            if (dias === 1) { h.setDate(h.getDate() - 1); d.setDate(d.getDate() - 1); }
            else if (dias > 1) d.setDate(d.getDate() - (dias - 1));
            this.f.desde = iso(d); this.f.hasta = iso(h);
            this.cargar(1);
        },
        params(extra = {}) {
            const p = new URLSearchParams();
            for (const [k, v] of Object.entries({ ...this.f, ...extra })) if (v !== '' && v !== null) p.set(k, v);
            return p.toString();
        },
        urlCsv() { return '{{ route('panel.sucesos.listar') }}?' + this.params({ csv: 1 }); },
        async cargar(pagina, silencioso = false) {
            if (!silencioso) this.cargando = true;
            const r = await fetch('{{ route('panel.sucesos.listar') }}?' + this.params({ page: pagina }), { headers: { Accept: 'application/json' } });
            this.cargando = false;
            if (r.status === 401 || r.status === 419) { location.href = '{{ route('login') }}'; return; }
            if (!r.ok) return;
            const j = await r.json();
            const abiertos = new Set(this.lista.filter(x => x._abierto).map(x => x.id));
            this.lista = j.sucesos.map(x => ({ ...x, _abierto: abiertos.has(x.id) }));
            this.pagina = j.pagina; this.paginas = j.paginas; this.total = j.total;
        },
        fecha(s) { return s.slice(8, 10) + '/' + s.slice(5, 7) + '/' + s.slice(0, 4); },
        nombreCat(c) { return CATS[c] || c; },
        colorCat(c) {
            return { sesion: 'bg-neutral-800 text-neutral-300', socio: 'bg-sky-950/60 text-sky-300', cobro: 'bg-green-950/60 text-green-400',
                     venta: 'bg-emerald-950/60 text-emerald-300', caja: 'bg-red-950/60 text-red-300', puerta: 'bg-amber-950/60 text-amber-300',
                     precio: 'bg-fuchsia-950/60 text-fuchsia-300', config: 'bg-violet-950/60 text-violet-300' }[c] || 'bg-neutral-800';
        },
    };
}
</script>
@endpush
