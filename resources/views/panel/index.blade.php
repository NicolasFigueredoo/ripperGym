@extends('layouts.app')
@section('titulo', 'Panel')

@push('head')
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<meta name="theme-color" content="#0A0A0A">
<style>
    [x-cloak] { display: none !important; }
    .pb-seguro { padding-bottom: env(safe-area-inset-bottom); }
</style>
@endpush

@section('contenido')
<div x-data="panel()" x-init="iniciar()" x-cloak class="min-h-screen">

    {{-- ============ BARRA SUPERIOR (celular) ============ --}}
    <header class="md:hidden sticky top-0 z-30 bg-ripper-dark/95 backdrop-blur border-b border-ripper-line">
        <div class="px-3 py-2.5 flex items-center gap-2">
            <button @click="menu = true" class="p-2 -ml-1 rounded-lg active:bg-ripper-card" aria-label="Menú">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
            <div class="flex-1 min-w-0">
                <div class="font-black leading-tight truncate" x-text="tituloVista()"></div>
                <div class="text-[11px] text-neutral-500 truncate" x-text="nombreSede()"></div>
            </div>
            <button @click="refrescar()" class="p-2 rounded-lg active:bg-ripper-card" aria-label="Actualizar">
                <svg class="w-5 h-5" :class="cargando && 'animate-spin'" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h5M20 20v-5h-5M5.6 15A7 7 0 0018.4 9M18.4 9H15m-9.8 6H9"/></svg>
            </button>
        </div>
    </header>

    {{-- ============ MENU LATERAL (compu fijo / celular desplegable) ============ --}}
    <div x-show="menu" x-transition.opacity @click="menu = false" class="md:hidden fixed inset-0 z-40 bg-black/70"></div>

    <aside class="fixed z-50 inset-y-0 left-0 w-72 md:w-60 bg-ripper-card border-r border-ripper-line flex flex-col transition-transform duration-200
                  md:translate-x-0"
           :class="menu ? 'translate-x-0' : '-translate-x-full md:translate-x-0'">
        <div class="px-5 pt-5 pb-4 flex items-center justify-between">
            <div>
                <div class="text-2xl font-black tracking-tight leading-none"><span class="text-ripper">RIPPER</span> GYM</div>
                <div class="text-[11px] text-neutral-500 mt-1">Panel de administración</div>
            </div>
            <button @click="menu = false" class="md:hidden p-1.5 rounded-lg text-neutral-400 active:bg-black" aria-label="Cerrar">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </div>

        <div class="px-4 pb-3">
            <label class="text-[11px] uppercase tracking-wide text-neutral-500">Sede</label>
            <select x-model="sede" @change="cambioSede()" class="mt-1 w-full bg-black border border-ripper-line rounded-lg px-3 py-2 text-sm">
                <option value="">Todas las sedes</option>
                @foreach ($sedes as $s)
                    <option value="{{ $s->id }}">{{ $s->nombre }}</option>
                @endforeach
            </select>
        </div>

        <nav class="flex-1 overflow-y-auto px-3 pb-4 space-y-4">
            <template x-for="g in grupos" :key="g.nombre">
                <div>
                    <div class="px-2 pb-1 text-[11px] uppercase tracking-wide text-neutral-600" x-text="g.nombre"></div>
                    <template x-for="it in g.items" :key="it.id">
                        <a :href="'#' + it.id" @click.prevent="ir(it.id)"
                           class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition"
                           :class="vista === it.id ? 'bg-ripper text-black font-bold' : 'text-neutral-300 hover:bg-black active:bg-black'">
                            <span class="w-5 h-5 shrink-0" x-html="it.icono"></span>
                            <span class="flex-1" x-text="it.nombre"></span>
                            <span x-show="badge(it.id)" x-text="badge(it.id)"
                                  class="text-[11px] font-bold rounded-full px-2 py-0.5"
                                  :class="vista === it.id ? 'bg-black text-ripper' : 'bg-ripper-line text-neutral-300'"></span>
                        </a>
                    </template>
                </div>
            </template>

            <div>
                <div class="px-2 pb-1 text-[11px] uppercase tracking-wide text-neutral-600">Socios</div>
                <a href="{{ route('panel.socios') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition text-neutral-300 hover:bg-black active:bg-black">
                    <span class="w-5 h-5 shrink-0"><svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.7 5.7L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.6a1 1 0 01.3-.7l6-6A6 6 0 1121 9z"/></svg></span>
                    <span class="flex-1">Altas, cobros y llaveros</span>
                </a>
                <a :href="'{{ route('panel.molinete') }}' + (sede ? '?sede=' + sede : '')" target="_blank"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition text-neutral-300 hover:bg-black active:bg-black">
                    <span class="w-5 h-5 shrink-0"><svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg></span>
                    <span class="flex-1">Pantalla molinete ↗</span>
                </a>
            </div>

            <div>
                <div class="px-2 pb-1 text-[11px] uppercase tracking-wide text-neutral-600">Control</div>
                <a href="{{ route('panel.sucesos') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition text-neutral-300 hover:bg-black active:bg-black">
                    <span class="w-5 h-5 shrink-0"><svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/></svg></span>
                    <span class="flex-1">Sucesos (movimientos)</span>
                </a>
            </div>
        </nav>

        <div class="p-4 border-t border-ripper-line pb-seguro">
            <div class="text-[11px] text-neutral-500 mb-2" x-text="hoy ? 'Actualizado ' + hoy.generado_at.slice(11,16) : ''"></div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="w-full text-sm text-neutral-300 border border-ripper-line rounded-lg py-2 hover:bg-black">Cerrar sesión</button>
            </form>
        </div>
    </aside>

    {{-- ============ CONTENIDO ============ --}}
    <main class="md:ml-60">
        <div class="max-w-6xl mx-auto px-4 py-5 md:py-8 space-y-5">

            {{-- Titulo (compu) --}}
            <div class="hidden md:flex items-end justify-between">
                <div>
                    <h1 class="text-2xl font-black" x-text="tituloVista()"></h1>
                    <div class="text-sm text-neutral-500" x-text="nombreSede()"></div>
                </div>
                <button @click="refrescar()" class="flex items-center gap-2 text-sm text-neutral-300 border border-ripper-line rounded-lg px-3 py-2 hover:bg-ripper-card">
                    <svg class="w-4 h-4" :class="cargando && 'animate-spin'" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h5M20 20v-5h-5M5.6 15A7 7 0 0018.4 9M18.4 9H15m-9.8 6H9"/></svg>
                    Actualizar
                </button>
            </div>

            <template x-if="error">
                <div class="bg-red-950/40 border border-red-900 text-red-300 text-sm rounded-xl px-4 py-3" x-text="error"></div>
            </template>

            {{-- ============ SELECTOR DE PERIODO ============ --}}
            <div x-show="usaPeriodo(vista)" class="bg-ripper-card border border-ripper-line rounded-2xl p-3 space-y-3">
                <div class="grid grid-cols-3 gap-1 bg-black rounded-xl p-1">
                    <template x-for="t in [['dia','Día'],['semana','Semana'],['mes','Mes']]" :key="t[0]">
                        <button @click="cambiarTipo(t[0])" class="py-2 rounded-lg text-sm font-semibold transition"
                                :class="periodo.tipo === t[0] ? 'bg-ripper text-black' : 'text-neutral-400'" x-text="t[1]"></button>
                    </template>
                </div>
                <div class="flex items-center gap-2">
                    <button @click="mover(-1)" class="p-2.5 rounded-xl border border-ripper-line active:bg-black" aria-label="Anterior">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                    </button>
                    <label class="flex-1 relative text-center">
                        <div class="font-bold" x-text="per ? per.rango.etiqueta : '…'"></div>
                        <div class="text-[11px] text-neutral-500">tocá para elegir fecha</div>
                        <input type="date" :value="periodo.fecha" :max="hoyISO()" @click="$event.target.showPicker && $event.target.showPicker()" @change="elegirFecha($event.target.value)" class="absolute inset-0 opacity-0 w-full cursor-pointer">
                    </label>
                    <button @click="mover(1)" :disabled="per && !per.rango.siguiente" class="p-2.5 rounded-xl border border-ripper-line active:bg-black disabled:opacity-30" aria-label="Siguiente">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                    </button>
                </div>
                <button x-show="per && !per.rango.es_actual" @click="irHoy()" class="w-full text-xs text-ripper py-1">Volver a hoy</button>
            </div>

            {{-- ===================================================== INICIO --}}
            <template x-if="vista === 'inicio' && hoy">
                <div class="space-y-5">
                    <div x-show="!sede && hoy.sedes.length > 1" class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <template x-for="s in hoy.sedes" :key="s.id">
                            <button @click="sede = String(s.id); cambioSede()" class="text-left bg-ripper-card border border-ripper-line rounded-2xl p-4 active:border-ripper md:hover:border-ripper">
                                <div class="flex items-center justify-between">
                                    <div class="font-bold" x-text="s.nombre"></div>
                                    <span class="flex items-center gap-1.5 text-xs" :class="s.agente_online ? 'text-green-400' : 'text-red-400'">
                                        <span class="w-2 h-2 rounded-full" :class="s.agente_online ? 'bg-green-400' : 'bg-red-500'"></span>
                                        <span x-text="s.agente_online ? 'En línea' : 'Sin conexión'"></span>
                                    </span>
                                </div>
                                <div class="grid grid-cols-3 gap-2 mt-3 text-center">
                                    <div><div class="text-2xl font-black text-ripper" x-text="s.adentro"></div><div class="text-[11px] text-neutral-500">adentro</div></div>
                                    <div><div class="text-2xl font-black" x-text="s.ingresos_hoy"></div><div class="text-[11px] text-neutral-500">socios hoy</div></div>
                                    <div><div class="text-base font-black pt-1.5" x-text="plata(s.cobrado_hoy)"></div><div class="text-[11px] text-neutral-500">cobrado</div></div>
                                </div>
                            </button>
                        </template>
                    </div>

                    <div x-show="estadoAgente()" class="flex items-center gap-2 text-xs rounded-xl px-3 py-2"
                         :class="estadoAgente() === 'ok' ? 'bg-green-950/40 text-green-400' : 'bg-red-950/40 text-red-400'">
                        <span class="w-2 h-2 rounded-full" :class="estadoAgente() === 'ok' ? 'bg-green-400' : 'bg-red-500'"></span>
                        <span x-text="estadoAgente() === 'ok' ? 'Agente de la sede en línea' : 'El agente de la sede no envía datos'"></span>
                    </div>

                    <div class="grid grid-cols-2 lg:grid-cols-3 gap-3">
                        <button @click="ir('adentro')" class="text-left bg-ripper text-black rounded-2xl p-4">
                            <div class="text-xs font-semibold opacity-70">Adentro ahora</div>
                            <div class="text-4xl md:text-5xl font-black mt-1" x-text="hoy.adentro.cantidad"></div>
                            <div class="text-[11px] opacity-70 mt-1" x-text="'últimos ' + hoy.permanencia_minutos + ' min'"></div>
                        </button>
                        <button @click="ir('ingresos')" class="text-left bg-ripper-card border border-ripper-line rounded-2xl p-4">
                            <div class="text-xs text-neutral-400" x-text="'Socios · ' + ini().corto"></div>
                            <div class="text-4xl font-black mt-1" x-text="ini().ingresos.socios"></div>
                            <div class="text-[11px] text-neutral-500 mt-1">
                                <span x-text="ini().ingresos.aceptados + ' pasadas'"></span> ·
                                <span class="text-red-400" x-text="ini().ingresos.rechazados + ' rech.'"></span>
                            </div>
                        </button>

                        <button @click="ir('vencimientos')" class="col-span-2 lg:col-span-1 text-left bg-ripper-card border border-ripper-line rounded-2xl p-4">
                            <div class="text-xs text-neutral-400">Vencen en 7 días</div>
                            <div class="text-3xl font-black mt-1" x-text="hoy.vencimientos.length"></div>
                            <div class="text-[11px] text-neutral-500 mt-1" x-text="hoy.vencimientos.filter(v => wa(v)).length + ' con WhatsApp'"></div>
                        </button>
                    </div>

                    {{-- Cobrado hoy por rubro --}}
                    <button @click="ir('cobros')" class="w-full text-left bg-ripper-card border border-ripper-line rounded-2xl p-4">
                        <div class="flex items-end justify-between">
                            <div>
                                <div class="text-xs text-neutral-400" x-text="'Cobrado · ' + ini().corto"></div>
                                <div class="text-3xl font-black" x-text="plata(ini().cobros.total.total)"></div>
                            </div>
                            <div class="text-right text-[11px] text-neutral-500">
                                <div>Efectivo <span class="text-white" x-text="plata(ini().cobros.total.efectivo)"></span></div>
                                <div>Electrónico <span class="text-white" x-text="plata(ini().cobros.total.electronico)"></span></div>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2 mt-3">
                            <template x-for="r in rubrosLista(ini().rubros)" :key="r.key">
                                <div class="bg-black rounded-xl px-3 py-2.5">
                                    <div class="flex items-center justify-between">
                                        <span class="text-sm font-semibold" :class="r.key === 'cuotas' ? 'text-ripper' : ''" x-text="r.nombre"></span>
                                        <span class="font-black" x-text="plata(r.datos.total)"></span>
                                    </div>
                                    <div class="flex justify-between text-[11px] text-neutral-500 mt-1">
                                        <span x-text="'Ef. ' + plata(r.datos.efectivo)"></span>
                                        <span x-text="'El. ' + plata(r.datos.electronico)"></span>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </button>

                    <div class="bg-ripper-card border border-ripper-line rounded-2xl p-4">
                        <div class="font-bold">Horarios pico</div>
                        <div class="text-xs text-neutral-500 mb-3">Promedio de ingresos por hora · últimos 30 días</div>
                        <div class="h-52 md:h-64"><canvas id="g_pico30"></canvas></div>
                    </div>

                    <div class="bg-ripper-card border border-ripper-line rounded-2xl p-4">
                        <div class="flex items-center justify-between mb-2">
                            <div class="font-bold" x-text="'Vendido · ' + ini().corto"></div>
                            <button @click="ir('productos')" class="text-xs text-ripper">Ver más</button>
                        </div>
                        <template x-for="p in ini().productos.slice(0, 6)" :key="p.articulo">
                            <div class="flex items-center gap-3 border-t border-ripper-line py-2 text-sm">
                                <span class="flex-1 min-w-0 truncate" x-text="p.articulo"></span>
                                <span class="text-ripper font-bold" x-text="p.cantidad"></span>
                                <span class="text-neutral-400 w-24 text-right" x-text="plata(p.total)"></span>
                            </div>
                        </template>
                        <div x-show="!ini().productos.length" class="py-4 text-center text-neutral-500 text-sm">Sin ventas en este período</div>
                    </div>
                </div>
            </template>

            {{-- ===================================================== ADENTRO --}}
            <template x-if="vista === 'adentro' && hoy">
                <div class="space-y-3">
                    <div class="bg-ripper text-black rounded-2xl p-4 flex items-center justify-between">
                        <div>
                            <div class="text-xs font-semibold opacity-70">Adentro ahora</div>
                            <div class="text-xs opacity-70" x-text="'cada ingreso cuenta ' + hoy.permanencia_minutos + ' min'"></div>
                        </div>
                        <div class="text-5xl font-black" x-text="hoy.adentro.cantidad"></div>
                    </div>
                    <input x-model="buscar" type="search" placeholder="Buscar socio…" class="w-full bg-ripper-card border border-ripper-line rounded-xl px-4 py-2.5 text-sm">
                    <div class="bg-ripper-card border border-ripper-line rounded-2xl divide-y divide-ripper-line">
                        <template x-for="p in filtrar(hoy.adentro.personas, ['nombre','dni'])" :key="p.sede_id + '-' + p.dni">
                            <div class="px-4 py-3 flex items-center gap-3">
                                <div class="flex-1 min-w-0">
                                    <div class="font-semibold truncate" x-text="p.nombre"></div>
                                    <div class="text-xs text-neutral-500 truncate" x-text="p.actividad + (sede ? '' : ' · ' + p.sede)"></div>
                                </div>
                                <div class="text-right shrink-0">
                                    <div class="text-sm" x-text="'entró ' + p.ingreso_at"></div>
                                    <div class="text-[11px] text-neutral-500" x-text="'sale ~' + p.salida_estimada"></div>
                                </div>
                            </div>
                        </template>
                        <div x-show="!hoy.adentro.personas.length" class="py-10 text-center text-neutral-500 text-sm">No hay nadie adentro</div>
                    </div>
                </div>
            </template>

            {{-- ===================================================== INGRESOS (periodo) --}}
            <template x-if="vista === 'ingresos' && per">
                <div class="space-y-4">
                    <div class="grid grid-cols-3 gap-3">
                        <div class="bg-ripper text-black rounded-2xl p-3 md:p-4">
                            <div class="text-[11px] md:text-xs font-semibold opacity-70">Socios</div>
                            <div class="text-3xl md:text-4xl font-black" x-text="per.ingresos.socios"></div>
                            <div class="text-[10px] md:text-[11px] opacity-70">distintos</div>
                        </div>
                        <div class="bg-ripper-card border border-ripper-line rounded-2xl p-3 md:p-4">
                            <div class="text-[11px] md:text-xs text-neutral-400">Pasadas</div>
                            <div class="text-3xl md:text-4xl font-black" x-text="per.ingresos.aceptados"></div>
                            <div class="text-[10px] md:text-[11px] text-neutral-500" x-text="per.rango.tipo === 'dia' ? 'en el día' : prom(per.ingresos.aceptados) + ' por día'"></div>
                        </div>
                        <div class="bg-ripper-card border border-ripper-line rounded-2xl p-3 md:p-4">
                            <div class="text-[11px] md:text-xs text-neutral-400">Rechazados</div>
                            <div class="text-3xl md:text-4xl font-black text-red-400" x-text="per.ingresos.rechazados"></div>
                            <div class="text-[10px] md:text-[11px] text-neutral-500">en molinete</div>
                        </div>
                    </div>

                    <div class="bg-ripper-card border border-ripper-line rounded-2xl p-4">
                        <div class="font-bold" x-text="per.rango.tipo === 'dia' ? 'Ingresos por hora' : 'Socios por día'"></div>
                        <div class="text-xs text-neutral-500 mb-3" x-text="per.rango.tipo === 'dia' ? 'Pasadas aceptadas en cada hora' : 'Socios distintos que vinieron cada día'"></div>
                        <div class="h-56 md:h-72"><canvas id="g_ingresos"></canvas></div>
                    </div>

                    <div x-show="per.rango.tipo !== 'dia'" class="bg-ripper-card border border-ripper-line rounded-2xl p-4">
                        <div class="font-bold">Horarios pico</div>
                        <div class="text-xs text-neutral-500 mb-3" x-text="'Promedio por hora en ' + per.rango.dias + ' días'"></div>
                        <div class="h-52 md:h-64"><canvas id="g_pico"></canvas></div>
                    </div>

                    <div class="bg-ripper-card border border-ripper-line rounded-2xl p-4">
                        <div class="font-bold mb-2">Motivos de rechazo</div>
                        <template x-for="(cant, motivo) in per.ingresos.rechazos_por_motivo" :key="motivo">
                            <div class="flex justify-between border-t border-ripper-line py-2 text-sm">
                                <span x-text="motivo"></span><span class="text-red-400 font-bold" x-text="cant"></span>
                            </div>
                        </template>
                        <div x-show="!Object.keys(per.ingresos.rechazos_por_motivo).length" class="py-4 text-center text-neutral-500 text-sm">Sin rechazos</div>
                    </div>
                </div>
            </template>

            {{-- ===================================================== COBROS (periodo) --}}
            <template x-if="vista === 'cobros' && per">
                <div class="space-y-4">
                    <div class="bg-ripper text-black rounded-2xl p-4">
                        <div class="text-xs font-semibold opacity-70">Total cobrado</div>
                        <div class="text-4xl font-black" x-text="plata(per.cobros.total.total)"></div>
                        <div class="grid grid-cols-2 gap-2 mt-3 text-sm">
                            <div class="bg-black/10 rounded-xl px-3 py-2"><div class="text-[11px] opacity-70">Efectivo</div><div class="font-bold" x-text="plata(per.cobros.total.efectivo)"></div></div>
                            <div class="bg-black/10 rounded-xl px-3 py-2"><div class="text-[11px] opacity-70">Electrónico</div><div class="font-bold" x-text="plata(per.cobros.total.electronico)"></div></div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <template x-for="r in rubrosLista(per.rubros)" :key="r.key">
                            <div class="bg-ripper-card border rounded-2xl p-4" :class="r.key === 'cuotas' ? 'border-ripper' : 'border-ripper-line'">
                                <div class="flex justify-between text-xs">
                                    <span class="font-semibold" :class="r.key === 'cuotas' ? 'text-ripper' : 'text-neutral-300'" x-text="r.nombre"></span>
                                    <span class="text-neutral-500" x-text="r.datos.cantidad + (r.key === 'cuotas' ? ' operaciones' : ' u.')"></span>
                                </div>
                                <div class="text-2xl font-black mt-1" x-text="plata(r.datos.total)"></div>
                                <div class="flex justify-between text-xs text-neutral-500 mt-2"><span>Efectivo</span><span class="text-white" x-text="plata(r.datos.efectivo)"></span></div>
                                <div class="flex justify-between text-xs text-neutral-500"><span>Electrónico</span><span class="text-white" x-text="plata(r.datos.electronico)"></span></div>
                                <template x-if="r.key === 'cuotas'">
                                    <div class="mt-3 pt-2 border-t border-ripper-line space-y-1">
                                        <template x-for="dd in [['cuotas','Cuotas'],['servicios','Pase x día / lockers']]" :key="dd[0]">
                                            <div class="flex justify-between text-xs">
                                                <span class="text-neutral-400" x-text="dd[1]"></span>
                                                <span x-text="plata(r.datos.detalle[dd[0]].total)"></span>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                                <button x-show="r.key === 'productos'" @click="ir(r.key)" class="mt-3 text-xs text-ripper">Ver artículos →</button>
                            </div>
                        </template>
                    </div>

                    <div class="bg-ripper-card border border-ripper-line rounded-2xl p-4">
                        <div class="font-bold mb-2">Ventas por categoría</div>
                        <template x-for="(nombre, key) in categorias" :key="key">
                            <button @click="usaCategoria(key) ? ir(key) : null" class="w-full flex items-center gap-3 border-t border-ripper-line py-2.5 text-sm text-left">
                                <span class="flex-1" x-text="nombre"></span>
                                <span class="text-neutral-500 text-xs" x-text="per.categorias[key].cantidad + ' u.'"></span>
                                <span class="font-bold w-28 text-right" x-text="plata(per.categorias[key].total)"></span>
                            </button>
                        </template>
                    </div>

                    <div class="bg-ripper-card border border-ripper-line rounded-2xl p-4">
                        <div class="font-bold" x-text="per.rango.tipo === 'dia' ? 'Cobros por hora' : 'Cobros por día'"></div>
                        <div class="flex gap-4 text-xs text-neutral-500 mb-3">
                            <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-ripper"></span>Cuotas</span>
                            <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-neutral-500"></span>Productos</span>
                        </div>
                        <div class="h-56 md:h-72"><canvas id="g_cobros"></canvas></div>
                    </div>
                </div>
            </template>

            {{-- ===================================================== PRODUCTOS (periodo) --}}
            <template x-if="usaCategoria(vista) && per">
                <div class="space-y-4">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="bg-ripper text-black rounded-2xl p-4">
                            <div class="text-xs font-semibold opacity-70">Vendido</div>
                            <div class="text-2xl md:text-3xl font-black" x-text="plata(per.categorias[vista].total)"></div>
                            <div class="text-[11px] opacity-70" x-text="'Ef. ' + plata(per.categorias[vista].efectivo) + ' · El. ' + plata(per.categorias[vista].electronico)"></div>
                        </div>
                        <div class="bg-ripper-card border border-ripper-line rounded-2xl p-4">
                            <div class="text-xs text-neutral-400">Unidades</div>
                            <div class="text-2xl md:text-3xl font-black" x-text="per.categorias[vista].cantidad"></div>
                            <div class="text-[11px] text-neutral-500" x-text="productosDe(vista).length + ' artículos distintos'"></div>
                        </div>
                    </div>

                    <div class="flex bg-ripper-card border border-ripper-line rounded-xl p-1">
                        <button @click="subvista = 'ventas'" class="flex-1 py-2 rounded-lg text-sm font-semibold" :class="subvista === 'ventas' ? 'bg-black text-ripper' : 'text-neutral-400'">Más vendidos</button>
                        <button @click="subvista = 'stock'" class="flex-1 py-2 rounded-lg text-sm font-semibold" :class="subvista === 'stock' ? 'bg-black text-ripper' : 'text-neutral-400'">Stock actual</button>
                    </div>

                    <input x-model="buscar" type="search" placeholder="Buscar artículo…" class="w-full bg-ripper-card border border-ripper-line rounded-xl px-4 py-2.5 text-sm">

                    <div x-show="subvista === 'ventas'" class="bg-ripper-card border border-ripper-line rounded-2xl divide-y divide-ripper-line">
                        <template x-for="(p, i) in filtrar(productosDe(vista), ['articulo'])" :key="p.articulo">
                            <div class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <span class="w-6 text-xs text-neutral-600" x-text="i + 1"></span>
                                    <span class="flex-1 min-w-0 truncate text-sm font-semibold" x-text="p.articulo"></span>
                                    <span class="text-ripper font-black" x-text="p.cantidad"></span>
                                </div>
                                <div class="flex items-center gap-3 mt-1.5 pl-9">
                                    <div class="flex-1 h-1.5 bg-black rounded-full overflow-hidden">
                                        <div class="h-full bg-ripper rounded-full" :style="'width:' + Math.max(3, p.cantidad / maxCantidad(vista) * 100) + '%'"></div>
                                    </div>
                                    <span class="text-xs text-neutral-400 w-24 text-right" x-text="plata(p.total)"></span>
                                </div>
                            </div>
                        </template>
                        <div x-show="!productosDe(vista).length" class="py-10 text-center text-neutral-500 text-sm">Sin ventas en este período</div>
                    </div>

                    <div x-show="subvista === 'stock'" class="bg-ripper-card border border-ripper-line rounded-2xl divide-y divide-ripper-line">
                        <template x-for="a in filtrar(stockDe(vista), ['nombre'])" :key="a.nombre">
                            <div class="px-4 py-3 flex items-center gap-3">
                                <div class="flex-1 min-w-0">
                                    <div class="text-sm font-semibold truncate" x-text="a.nombre"></div>
                                    <div class="text-xs text-neutral-500" x-text="plata(a.precio)"></div>
                                </div>
                                <span class="text-sm font-black rounded-lg px-2.5 py-1"
                                      :class="a.stock <= 0 ? 'bg-red-950 text-red-400' : (a.stock <= 3 ? 'bg-yellow-950 text-ripper' : 'bg-black text-neutral-300')"
                                      x-text="a.stock"></span>
                            </div>
                        </template>
                        <div x-show="!stockDe(vista).length" class="py-10 text-center text-neutral-500 text-sm">No hay artículos cargados en esta categoría</div>
                    </div>
                    <div class="text-[11px] text-neutral-600 text-center">¿Un artículo está en la categoría equivocada? Cambialo en <a href="#categorias" @click.prevent="ir('categorias')" class="text-ripper">Categorías</a>.</div>
                </div>
            </template>

            {{-- ===================================================== VENCIMIENTOS --}}
            <template x-if="vista === 'vencimientos' && hoy">
                <div class="space-y-3">
                    <input x-model="buscar" type="search" placeholder="Buscar por nombre o DNI…" class="w-full bg-ripper-card border border-ripper-line rounded-xl px-4 py-2.5 text-sm">
                    <div class="bg-ripper-card border border-ripper-line rounded-2xl divide-y divide-ripper-line">
                        <template x-for="v in filtrar(hoy.vencimientos, ['nombre','apellido','dni'])" :key="v.sede + v.dni">
                            <div class="px-4 py-3 flex items-center gap-3">
                                <div class="w-12 shrink-0 text-center">
                                    <div class="text-lg font-black text-ripper leading-none" x-text="fechaCorta(v.vence)"></div>
                                    <div class="text-[10px] text-neutral-500 mt-0.5" x-text="diasHasta(v.vence)"></div>
                                </div>
                                <div class="flex-1 min-w-0">
                                    <div class="font-semibold truncate" x-text="(v.nombre || '') + ' ' + (v.apellido || '')"></div>
                                    <div class="text-xs text-neutral-500 truncate" x-text="(v.plan || '') + ' · DNI ' + v.dni + (sede ? '' : ' · ' + v.sede)"></div>
                                </div>
                                <a x-show="wa(v)" :href="wa(v)" target="_blank" class="shrink-0 bg-green-600 active:bg-green-500 text-white rounded-full p-2.5" aria-label="WhatsApp">
                                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2a10 10 0 00-8.6 15.1L2 22l5-1.3A10 10 0 1012 2zm0 18.2a8.2 8.2 0 01-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1112 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 01-3.3-2.9c-.3-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.9c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 00-.7.3 3 3 0 00-.9 2.2 5.2 5.2 0 001.1 2.7 11.8 11.8 0 004.5 4c1.7.7 2.3.8 3.2.6.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.1-.3-.2-.5-.3z"/></svg>
                                </a>
                                <span x-show="!wa(v)" class="shrink-0 text-[11px] text-neutral-600 w-10 text-center">sin tel.</span>
                            </div>
                        </template>
                        <div x-show="!hoy.vencimientos.length" class="py-10 text-center text-neutral-500 text-sm">Nadie vence en los próximos 7 días</div>
                    </div>
                </div>
            </template>

            {{-- ===================================================== CATEGORIAS --}}
            <template x-if="vista === 'categorias'">
                <div class="space-y-3">
                    <div class="text-sm text-neutral-400">Los artículos se clasifican solos por el nombre. Si alguno quedó mal, cambiale la categoría acá y se aplica a todas las sedes.</div>
                    <div class="flex gap-1 overflow-x-auto pb-1">
                        <button @click="catFiltro = ''" class="shrink-0 px-3 py-1.5 rounded-full text-xs font-semibold" :class="catFiltro === '' ? 'bg-ripper text-black' : 'bg-ripper-card text-neutral-400'">Todos</button>
                        <template x-for="(nombre, key) in categorias" :key="key">
                            <button @click="catFiltro = key" class="shrink-0 px-3 py-1.5 rounded-full text-xs font-semibold" :class="catFiltro === key ? 'bg-ripper text-black' : 'bg-ripper-card text-neutral-400'" x-text="nombre"></button>
                        </template>
                    </div>
                    <input x-model="buscar" type="search" placeholder="Buscar artículo…" class="w-full bg-ripper-card border border-ripper-line rounded-xl px-4 py-2.5 text-sm">
                    <div x-show="!cats" class="py-10 text-center text-neutral-500 text-sm">Cargando…</div>
                    <div x-show="cats" class="bg-ripper-card border border-ripper-line rounded-2xl divide-y divide-ripper-line">
                        <template x-for="a in articulosFiltrados()" :key="a.nombre">
                            <div class="px-4 py-3 flex items-center gap-3">
                                <div class="flex-1 min-w-0">
                                    <div class="text-sm font-semibold truncate" x-text="a.nombre"></div>
                                    <div class="text-[11px] text-neutral-500" x-text="a.ventas + ' ventas' + (a.manual ? ' · asignada a mano' : '')"></div>
                                </div>
                                <select @change="guardarCategoria(a, $event.target.value)" class="bg-black border rounded-lg px-2 py-1.5 text-xs max-w-[9.5rem]"
                                        :class="a.manual ? 'border-ripper text-ripper' : 'border-ripper-line'">
                                    <option value="auto" :selected="!a.manual" x-text="'Auto (' + categorias[a.automatica] + ')'"></option>
                                    <template x-for="(nombre, key) in categorias" :key="key">
                                        <option :value="key" :selected="a.manual && a.categoria === key" x-text="nombre"></option>
                                    </template>
                                </select>
                            </div>
                        </template>
                    </div>
                </div>
            </template>

            <template x-if="!hoy && !error">
                <div class="py-20 text-center text-neutral-500">Cargando…</div>
            </template>
        </div>
    </main>

    @include('panel._popup-ingresos')
</div>
@endsection

@push('scripts')
<script>
function panel() {
    const ic = p => `<svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="${p}"/></svg>`;
    const VISTAS = {
        inicio:       { nombre: 'Inicio',        icono: ic('M3 12l9-9 9 9M5 10v10h5v-6h4v6h5V10') },
        adentro:      { nombre: 'Adentro ahora', icono: ic('M17 20h5v-2a4 4 0 00-5-3.9M9 20H2v-2a4 4 0 014-4h2a4 4 0 014 4v2M13 7a4 4 0 11-8 0 4 4 0 018 0zm6 2a3 3 0 11-6 0 3 3 0 016 0z') },
        ingresos:     { nombre: 'Ingresos',      icono: ic('M11 16l-4-4m0 0l4-4m-4 4h14M7 20H5a2 2 0 01-2-2V6a2 2 0 012-2h2') },
        cobros:       { nombre: 'Cobros',        icono: ic('M12 8c-2 0-3 .9-3 2s1 2 3 2 3 .9 3 2-1 2-3 2m0-8V6m0 10v2m9-6a9 9 0 11-18 0 9 9 0 0118 0z') },
        productos:    { nombre: 'Productos',     icono: ic('M8 2h8l1 4H7l1-4zM6 6h12l-1 15a1 1 0 01-1 1H8a1 1 0 01-1-1L6 6z') },
        vencimientos: { nombre: 'Vencimientos',  icono: ic('M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z') },
        categorias:   { nombre: 'Categorías',    icono: ic('M7 7h.01M3 3h8l10 10-8 8L3 11V3z') },
    };
    const item = id => ({ id, ...VISTAS[id] });

    return {
        vista: 'inicio', menu: false, sede: '', buscar: '', subvista: 'ventas',
        hoy: null, per: null, cats: null, catFiltro: '',
        periodo: { tipo: 'dia', fecha: null },
        cargando: false, error: '', charts: {},
        categorias: @json($categorias),
        grupos: [
            { nombre: 'Hoy', items: [item('inicio'), item('adentro'), item('vencimientos')] },
            { nombre: 'Reportes', items: [item('ingresos'), item('cobros')] },
            { nombre: 'Ventas', items: [item('productos')] },
            { nombre: 'Configuración', items: [item('categorias')] },
        ],

        iniciar() {
            this.periodo.fecha = this.hoyISO();
            const h = location.hash.replace('#', '');
            if (VISTAS[h]) this.vista = h;
            this.cargarHoy().then(() => this.alEntrar());
            setInterval(() => this.cargarHoy(), 30000);
            setInterval(() => { if (this.usaPeriodo(this.vista) && this.per && this.per.rango.es_actual) this.cargarPeriodo(); }, 60000);
            window.addEventListener('hashchange', () => {
                const v = location.hash.replace('#', '');
                if (VISTAS[v] && v !== this.vista) { this.vista = v; this.alEntrar(); }
            });
            document.addEventListener('visibilitychange', () => { if (!document.hidden) this.refrescar(); });
        },

        // ---------- navegacion
        ir(v) {
            this.menu = false;
            this.buscar = '';
            this.subvista = 'ventas';
            if (this.vista === v) { window.scrollTo({ top: 0, behavior: 'smooth' }); return; }
            this.vista = v;
            history.replaceState(null, '', '#' + v);
            window.scrollTo(0, 0);
            this.alEntrar();
        },
        irPeriodoHoy(v) { this.periodo = { tipo: 'dia', fecha: this.hoyISO() }; this.per = null; this.ir(v); },
        alEntrar() {
            if (this.usaPeriodo(this.vista)) this.cargarPeriodo();
            else if (this.vista === 'categorias') this.cargarCategorias();
            else this.$nextTick(() => this.dibujar());
        },
        usaPeriodo(v) { return ['inicio', 'ingresos', 'cobros', 'productos'].includes(v); },
        usaCategoria(v) { return v === 'productos'; },
        tituloVista() { return VISTAS[this.vista].nombre; },
        nombreSede() {
            if (!this.sede) return 'Todas las sedes';
            const s = this.hoy && this.hoy.sedes.find(x => String(x.id) === this.sede);
            return s ? s.nombre : '';
        },
        badge(id) {
            if (!this.hoy) return '';
            if (id === 'adentro') return this.hoy.adentro.cantidad || '';
            if (id === 'vencimientos') return this.hoy.vencimientos.length || '';
            return '';
        },
        estadoAgente() {
            if (!this.hoy || !this.sede) return '';
            const s = this.hoy.sedes.find(x => String(x.id) === this.sede);
            return s ? (s.agente_online ? 'ok' : 'off') : '';
        },
        cambioSede() { this.menu = false; this.refrescar(); },
        refrescar() { this.cargarHoy().then(() => this.alEntrar()); },

        // ---------- periodo
        cambiarTipo(t) { this.periodo.tipo = t; this.cargarPeriodo(); },
        mover(dir) {
            if (!this.per) return;
            const f = dir < 0 ? this.per.rango.anterior : this.per.rango.siguiente;
            if (!f) return;
            this.periodo.fecha = f;
            this.cargarPeriodo();
        },
        elegirFecha(f) { if (f) { this.periodo.fecha = f; this.cargarPeriodo(); } },
        irHoy() { this.periodo.fecha = this.hoyISO(); this.cargarPeriodo(); },

        // ---------- datos
        async pedir(url) {
            const r = await fetch(url, { headers: { Accept: 'application/json' } });
            if (r.status === 401 || r.status === 419) { location.href = '{{ route('login') }}'; throw new Error('sesión vencida'); }
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.json();
        },
        async cargarHoy() {
            this.cargando = true;
            try {
                this.hoy = await this.pedir('{{ route('panel.resumen') }}' + (this.sede ? '?sede=' + this.sede : ''));
                this.error = '';
                if (!this.usaPeriodo(this.vista)) this.$nextTick(() => this.dibujar());
            } catch (e) {
                this.error = 'No se pudo actualizar (' + e.message + '). Revisá la conexión.';
            } finally { this.cargando = false; }
        },
        async cargarPeriodo() {
            this.cargando = true;
            const p = new URLSearchParams({ tipo: this.periodo.tipo, fecha: this.periodo.fecha });
            if (this.sede) p.set('sede', this.sede);
            try {
                this.per = await this.pedir('{{ route('panel.periodo') }}?' + p.toString());
                this.periodo.fecha = this.per.rango.fecha;
                this.error = '';
                this.$nextTick(() => this.dibujar());
            } catch (e) {
                this.error = 'No se pudo cargar el período (' + e.message + ').';
            } finally { this.cargando = false; }
        },
        async cargarCategorias() {
            try {
                const r = await this.pedir('{{ route('panel.categorias') }}');
                this.cats = r.articulos;
            } catch (e) { this.error = 'No se pudieron cargar las categorías (' + e.message + ').'; }
        },
        async guardarCategoria(a, categoria) {
            try {
                const r = await fetch('{{ route('panel.categorias.guardar') }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: JSON.stringify({ nombre: a.nombre, categoria }),
                });
                if (!r.ok) throw new Error('HTTP ' + r.status);
                const j = await r.json();
                a.manual = categoria !== 'auto';
                a.categoria = j.categoria;
                this.per = null;
            } catch (e) { this.error = 'No se pudo guardar la categoría (' + e.message + ').'; }
        },

        // ---------- listas
        filtrar(lista, campos) {
            const q = this.buscar.trim().toLowerCase();
            if (!q || !lista) return lista || [];
            return lista.filter(x => campos.map(c => x[c] || '').join(' ').toLowerCase().includes(q));
        },
        // datos del Inicio: del periodo elegido si ya cargo, si no los de hoy
        ini() {
            if (this.per) return { ingresos: this.per.ingresos, cobros: this.per.cobros, rubros: this.per.rubros, productos: this.per.productos, corto: this.etiquetaCorta() };
            return { ingresos: this.hoy.ingresos_hoy, cobros: this.hoy.cobros_hoy, rubros: this.hoy.rubros_hoy, productos: this.hoy.productos_hoy, corto: 'hoy' };
        },
        etiquetaCorta() {
            const r = this.per.rango;
            if (r.tipo === 'dia') return r.es_actual ? 'hoy' : this.fechaCorta(r.fecha);
            if (r.tipo === 'semana') return r.es_actual ? 'esta semana' : 'semana del ' + this.fechaCorta(r.desde);
            return r.es_actual ? 'este mes' : r.etiqueta.toLowerCase();
        },
        rubrosLista(r) {
            if (!r) return [];
            return [['cuotas', 'Cuotas'], ['productos', 'Productos']].map(([key, nombre]) => ({ key, nombre, datos: r[key] }));
        },
        productosDe(cat) { return this.per ? this.per.productos.filter(p => p.categoria === cat) : []; },
        stockDe(cat) { return this.per ? this.per.stock.filter(p => p.categoria === cat) : []; },
        maxCantidad(cat) { return Math.max(1, ...this.productosDe(cat).map(p => p.cantidad)); },
        articulosFiltrados() {
            if (!this.cats) return [];
            return this.filtrar(this.cats, ['nombre']).filter(a => !this.catFiltro || a.categoria === this.catFiltro);
        },

        // ---------- graficos
        dibujar() {
            if (this.vista === 'inicio' && this.hoy) {
                const horas = [...Array(18).keys()].map(i => i + 6);
                this.barras('g_pico30', horas.map(h => h + 'h'), [{ data: horas.map(h => this.hoy.horarios_pico.promedio_por_hora[h]) }], { resaltar: true, sufijo: ' ingresos/h' });
            }
            if (this.vista === 'ingresos' && this.per) {
                const s = this.per.serie;
                const campo = this.per.rango.tipo === 'dia' ? 'pasadas' : 'socios';
                this.barras('g_ingresos', s.map(x => x.etiqueta), [{ data: s.map(x => x[campo]) }], { resaltar: true, sufijo: campo === 'socios' ? ' socios' : ' pasadas' });
                if (this.per.rango.tipo !== 'dia') {
                    const horas = [...Array(18).keys()].map(i => i + 6);
                    this.barras('g_pico', horas.map(h => h + 'h'), [{ data: horas.map(h => this.per.pico[h]) }], { resaltar: true, sufijo: ' ingresos/h' });
                }
            }
            if (this.vista === 'cobros' && this.per) {
                const s = this.per.serie;
                this.barras('g_cobros', s.map(x => x.etiqueta), [
                    { label: 'Cuotas', data: s.map(x => x.cuotas), backgroundColor: '#FACC15' },
                    { label: 'Productos', data: s.map(x => x.ventas), backgroundColor: '#737373' },
                ], { apilado: true, plata: true });
            }
        },
        barras(id, labels, datasets, op = {}) {
            const el = document.getElementById(id);
            if (!el || !window.Chart) return;
            if (op.resaltar) {
                const max = Math.max(...datasets[0].data);
                datasets[0].backgroundColor = datasets[0].data.map(v => v > 0 && v >= max * 0.85 ? '#FACC15' : '#525252');
            }
            datasets.forEach(d => d.borderRadius = 4);
            const vieja = this.charts[id];
            if (vieja && vieja.canvas === el) {
                vieja.data.labels = labels;
                vieja.data.datasets = datasets;
                vieja.update('none');
                return;
            }
            if (vieja) vieja.destroy();
            const fmt = v => op.plata ? this.plataCorta(v) : v;
            this.charts[id] = new Chart(el, {
                type: 'bar',
                data: { labels, datasets },
                options: {
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: { callbacks: { label: c => (c.dataset.label ? c.dataset.label + ': ' : '') + (op.plata ? this.plata(c.raw) : c.raw + (op.sufijo || '')) } },
                    },
                    scales: {
                        x: { stacked: !!op.apilado, ticks: { color: '#737373', maxRotation: 0, autoSkip: true, autoSkipPadding: 4 }, grid: { display: false } },
                        y: { stacked: !!op.apilado, beginAtZero: true, ticks: { color: '#737373', callback: fmt }, grid: { color: '#262626' } },
                    },
                },
            });
        },

        // ---------- formatos
        plata(n) { return new Intl.NumberFormat('es-AR', { style: 'currency', currency: 'ARS', maximumFractionDigits: 0 }).format(n || 0); },
        plataCorta(n) { return n >= 1e6 ? '$' + (n / 1e6).toFixed(1) + 'M' : (n >= 1e3 ? '$' + Math.round(n / 1e3) + 'k' : '$' + n); },
        prom(total) { return this.per ? Math.round(total / Math.max(1, this.per.rango.dias)) : 0; },
        hoyISO() { const d = new Date(); d.setMinutes(d.getMinutes() - d.getTimezoneOffset()); return d.toISOString().slice(0, 10); },
        fechaCorta(f) { if (!f) return ''; const [a, m, d] = f.slice(0, 10).split('-'); return d + '/' + m; },
        diasHasta(f) {
            const n = Math.round((new Date(f.slice(0, 10) + 'T00:00:00') - new Date(this.hoyISO() + 'T00:00:00')) / 864e5);
            return n === 0 ? 'hoy' : (n === 1 ? 'mañana' : 'en ' + n + ' días');
        },
        wa(v) {
            let t = String(v.telefono || '').replace(/\D/g, '');
            if (t.length < 8) return '';
            if (t.startsWith('0')) t = t.slice(1);
            if (!t.startsWith('54')) t = '549' + t;
            const msg = `Hola ${v.nombre || ''}! Te recordamos que tu cuota en Ripper Gym vence el ${this.fechaCorta(v.vence)}. ¡Te esperamos!`;
            return 'https://wa.me/' + t + '?text=' + encodeURIComponent(msg);
        },
    };
}
</script>
@endpush