@extends('layouts.app')
@section('titulo', 'Molinete')

@push('head')
<meta name="theme-color" content="#0A0A0A">
<style>
    [x-cloak] { display: none !important; }
    @keyframes entra { from { opacity: 0; transform: scale(.97); } to { opacity: 1; transform: none; } }
    .entra { animation: entra .35s ease-out; }
</style>
@endpush

@section('contenido')
<div x-data="molinete()" x-init="iniciar()" x-cloak class="h-screen flex flex-col overflow-hidden select-none">

    {{-- Barra superior: se esconde sola en pantalla completa --}}
    <header class="shrink-0 px-6 h-16 flex items-center gap-4 border-b border-ripper-line" x-show="!completa || mostrarBarra">
        <div class="text-2xl font-black tracking-tight"><span class="text-ripper">RIPPER</span> GYM</div>
        <select x-model="sede" @change="cambioSede()" class="bg-black border border-ripper-line rounded-lg px-2 py-1.5 text-sm">
            <option value="">Todas las sedes</option>
            @foreach ($sedes as $s)
                <option value="{{ $s->id }}">{{ $s->nombre }}</option>
            @endforeach
        </select>
        <div class="flex-1"></div>
        <label class="flex items-center gap-2 text-sm text-neutral-400 cursor-pointer">
            <input type="checkbox" x-model="sonido" @change="guardarSonido()" class="accent-yellow-400"> Sonido
        </label>
        <button @click="pantallaCompleta()" class="text-sm border border-ripper-line rounded-lg px-3 py-1.5 hover:bg-ripper-card">Pantalla completa</button>
        <div class="text-3xl font-black tabular-nums" x-text="reloj"></div>
    </header>

    {{-- Ultima pasada --}}
    <main class="flex-1 min-h-0 flex items-center justify-center p-6" @mousemove="verBarra()">
        {{-- x-for con key: cada pasada nueva vuelve a dibujar la tarjeta (y la animacion) --}}
        <template x-for="a in (actual && !inactivo ? [actual] : [])" :key="a.id">
            <div class="entra w-full max-w-6xl flex gap-10 items-center">
                <div class="w-[22rem] h-[29rem] shrink-0 rounded-3xl overflow-hidden bg-ripper-card border-4 flex items-center justify-center"
                     :class="colorBorde(actual)">
                    <template x-if="actual.foto"><img :src="actual.foto" class="w-full h-full object-cover" alt=""></template>
                    <template x-if="!actual.foto"><span class="text-[10rem] font-black text-neutral-700" x-text="actual.nombre.slice(0, 1)"></span></template>
                </div>
                <div class="flex-1 min-w-0">
                    <div class="inline-block rounded-2xl px-6 py-2 text-4xl font-black uppercase tracking-wide"
                         :class="actual.denegado ? 'bg-red-600 text-white' : 'bg-green-600 text-white'"
                         x-text="actual.denegado ? 'Acceso denegado' : '¡Bienvenido/a!'"></div>
                    <div class="mt-5 text-6xl font-black leading-tight break-words" x-text="actual.nombre"></div>
                    <div class="mt-2 text-2xl text-neutral-400">
                        <span x-show="actual.dni" x-text="'DNI ' + actual.dni"></span>
                        <span x-show="!sede" x-text="' · ' + actual.sede"></span>
                        <span x-text="' · ' + actual.hora + ' hs'"></span>
                    </div>
                    <div x-show="actual.denegado" class="mt-6 text-4xl font-bold text-red-400" x-text="actual.motivo || 'Sin motivo informado'"></div>
                    <div class="mt-6 grid grid-cols-2 gap-4 max-w-2xl">
                        <div class="bg-ripper-card border border-ripper-line rounded-2xl px-5 py-4">
                            <div class="text-sm uppercase tracking-wide text-neutral-500">Actividad</div>
                            <div class="text-2xl font-bold mt-1 truncate" x-text="actual.actividad || '—'"></div>
                        </div>
                        <div class="bg-ripper-card border rounded-2xl px-5 py-4" :class="actual.dias !== null && actual.dias <= 3 ? 'border-amber-600' : 'border-ripper-line'">
                            <div class="text-sm uppercase tracking-wide text-neutral-500">Cuota</div>
                            <div class="text-2xl font-bold mt-1" :class="colorVence(actual)" x-text="textoVence(actual)"></div>
                        </div>
                        <div x-show="actual.clases !== null" class="col-span-2 bg-ripper-card border border-ripper-line rounded-2xl px-5 py-4">
                            <div class="text-sm uppercase tracking-wide text-neutral-500">Ingresos que le quedan</div>
                            <div class="text-4xl font-black mt-1" :class="actual.clases <= 2 ? 'text-amber-300' : 'text-ripper'" x-text="actual.clases"></div>
                        </div>
                    </div>
                </div>
            </div>
        </template>
        <template x-if="!actual || inactivo">
            <div class="text-center">
                <div class="text-8xl font-black"><span class="text-ripper">RIPPER</span> GYM</div>
                <div class="mt-6 text-3xl text-neutral-400">Apoyá tu llavero en el molinete</div>
                <div class="mt-10 text-7xl font-black tabular-nums text-neutral-300" x-text="reloj"></div>
                <div x-show="error" class="mt-6 text-red-400" x-text="error"></div>
            </div>
        </template>
    </main>

    {{-- Ultimas pasadas --}}
    <footer class="shrink-0 border-t border-ripper-line px-4 py-3">
        <div class="flex gap-3 overflow-hidden">
            <template x-for="it in historial" :key="it.id">
                <div class="w-56 shrink-0 bg-ripper-card border border-ripper-line rounded-xl p-2 flex items-center gap-2">
                    <div class="w-10 h-12 rounded-lg bg-black overflow-hidden flex items-center justify-center text-neutral-600 font-black shrink-0">
                        <template x-if="it.foto"><img :src="it.foto" class="w-full h-full object-cover" alt=""></template>
                        <template x-if="!it.foto"><span x-text="it.nombre.slice(0, 1)"></span></template>
                    </div>
                    <div class="min-w-0">
                        <div class="text-sm font-semibold truncate" x-text="it.nombre"></div>
                        <div class="text-[11px]" :class="it.denegado ? 'text-red-400' : 'text-green-400'" x-text="it.hora + ' · ' + (it.denegado ? (it.motivo || 'Denegado') : 'Ingresó')"></div>
                    </div>
                </div>
            </template>
            <div x-show="!historial.length" class="text-sm text-neutral-600 py-3">Todavía no hay pasadas.</div>
        </div>
        <div class="text-[10px] text-neutral-600 mt-1">Las pasadas llegan desde la PC del gimnasio. Si tarda, revisá que la PC tenga internet.</div>
    </footer>
</div>
@endsection

@push('scripts')
<script>
function molinete() {
    const leer = k => { try { return localStorage.getItem(k); } catch (e) { return null; } };
    const INACTIVO_SEG = 40;   // a los 40 s sin pasadas vuelve a la pantalla de espera
    return {
        sede: @json($sedeInicial ? (string) $sedeInicial : ''),
        actual: null, historial: [], ultimoId: null, timer: null, ultimaVez: 0, inactivo: true,
        reloj: '', completa: false, mostrarBarra: true, barraTimer: null, sonido: leer('rg_molinete_sonido') === '1', error: '', audio: null,

        iniciar() {
            if (!this.sede) this.sede = leer('rg_molinete_sede') || '';
            this.tic(); setInterval(() => this.tic(), 1000);
            document.addEventListener('fullscreenchange', () => { this.completa = !!document.fullscreenElement; this.verBarra(); });
            this.consultar();
        },
        tic() {
            const d = new Date();
            this.reloj = String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
            this.inactivo = !this.actual || (Date.now() - this.ultimaVez) / 1000 > INACTIVO_SEG;
        },
        cambioSede() {
            try { localStorage.setItem('rg_molinete_sede', this.sede); } catch (e) {}
            history.replaceState(null, '', this.sede ? '?sede=' + this.sede : location.pathname);
            this.ultimoId = null; this.actual = null; this.historial = [];
            this.consultar();
        },
        async consultar() {
            clearTimeout(this.timer);
            try {
                const p = new URLSearchParams();
                if (this.sede) p.set('sede', this.sede);
                if (this.ultimoId !== null) p.set('despues', this.ultimoId);
                const r = await fetch('{{ route('panel.ingresos') }}?' + p, { headers: { Accept: 'application/json' } });
                if (r.status === 401 || r.status === 419) { location.href = '{{ route('login') }}'; return; }
                if (!r.ok) throw new Error();
                const j = await r.json();
                this.error = '';
                if (this.ultimoId === null) {
                    // primera carga: la ultima pasada solo se muestra en grande si fue hace poco
                    this.historial = j.ingresos.slice().reverse().slice(0, 8);
                    const ult = j.ingresos[j.ingresos.length - 1];
                    if (ult) {
                        this.actual = ult;
                        const hace = (new Date(j.ahora.replace(' ', 'T')) - new Date(ult.ingreso_at.replace(' ', 'T'))) / 1000;
                        this.ultimaVez = Date.now() - hace * 1000;
                    }
                } else if (j.ingresos.length) {
                    for (const it of j.ingresos) this.historial.unshift(it);
                    this.historial = this.historial.slice(0, 8);
                    this.actual = j.ingresos[j.ingresos.length - 1];
                    this.ultimaVez = Date.now();
                    this.pitar(this.actual.denegado);
                }
                this.ultimoId = j.ultimo_id;
                this.tic();
            } catch (e) {
                this.error = 'Sin conexión con el servidor. Reintentando…';
            }
            this.timer = setTimeout(() => this.consultar(), 2000);
        },
        pitar(mal) {
            if (!this.sonido) return;
            try {
                this.audio = this.audio || new (window.AudioContext || window.webkitAudioContext)();
                const o = this.audio.createOscillator(), g = this.audio.createGain();
                o.frequency.value = mal ? 220 : 880; o.type = mal ? 'square' : 'sine';
                g.gain.value = 0.15; o.connect(g); g.connect(this.audio.destination);
                o.start(); o.stop(this.audio.currentTime + (mal ? 0.6 : 0.18));
            } catch (e) {}
        },
        guardarSonido() { try { localStorage.setItem('rg_molinete_sonido', this.sonido ? '1' : '0'); } catch (e) {} if (this.sonido) this.pitar(false); },
        pantallaCompleta() { document.documentElement.requestFullscreen && document.documentElement.requestFullscreen(); },
        verBarra() {
            this.mostrarBarra = true; clearTimeout(this.barraTimer);
            if (this.completa) this.barraTimer = setTimeout(() => this.mostrarBarra = false, 3000);
        },
        colorBorde(it) { return it.denegado ? 'border-red-600' : (it.dias !== null && it.dias <= 3 ? 'border-amber-500' : 'border-green-600'); },
        colorVence(it) { return it.dias === null ? 'text-neutral-300' : (it.dias < 0 ? 'text-red-400' : (it.dias <= 3 ? 'text-amber-300' : 'text-green-400')); },
        textoVence(it) {
            if (it.dias === null) return '—';
            const f = it.vence.slice(8, 10) + '/' + it.vence.slice(5, 7);
            if (it.dias < 0) return 'Vencida el ' + f;
            if (it.dias === 0) return 'Vence hoy';
            return 'Al día hasta el ' + f + ' (' + it.dias + ' d)';
        },
    };
}
</script>
@endpush
