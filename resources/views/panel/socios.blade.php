@extends('layouts.app')
@section('titulo', 'Recepción')

@push('head')
<meta name="theme-color" content="#0A0A0A">
<style>
    [x-cloak] { display: none !important; }
    .inp { width: 100%; background: #000; border: 1px solid #262626; border-radius: .5rem; padding: .45rem .65rem; }
    .inp:focus { outline: none; border-color: #FACC15; }
    .lbl { font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: #a3a3a3; }
    .seg { display: grid; gap: 2px; background: #000; border-radius: .6rem; padding: 2px; }
    .seg button { padding: .4rem .5rem; border-radius: .5rem; font-size: .85rem; font-weight: 600; color: #d4d4d4; }
    .seg button.on { background: #FACC15; color: #000; }
    input[type=number]::-webkit-inner-spin-button { opacity: .4; }
</style>
@endpush

@section('contenido')
<div x-data="recepcion()" x-init="iniciar()" x-cloak class="h-screen flex flex-col overflow-hidden">

    {{-- ============ BARRA SUPERIOR ============ --}}
    <header class="shrink-0 bg-ripper-dark border-b border-ripper-line">
        <div class="px-4 h-14 flex items-center gap-3">
            @if ($esAdmin)
                <a href="{{ route('panel') }}" class="p-1.5 -ml-1 rounded-lg hover:bg-ripper-card" title="Volver al panel">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                </a>
            @endif
            <div class="font-black leading-none mr-2"><span class="text-ripper">RIPPER</span> GYM
                <div class="text-[10px] font-normal text-neutral-500 mt-0.5">{{ auth()->user()->name }} · {{ $esAdmin ? 'Admin' : 'Cajero' }}</div>
            </div>
            <nav class="flex gap-1 bg-black rounded-xl p-1">
                <template x-for="t in [['socios','Socios'],['vender','Vender'],['caja','Caja del día']]" :key="t[0]">
                    <button @click="irTab(t[0])" class="px-4 py-1.5 rounded-lg text-sm font-bold"
                            :class="tab === t[0] ? 'bg-ripper text-black' : 'text-neutral-300 hover:bg-ripper-card'" x-text="t[1]"></button>
                </template>
            </nav>
            <div class="flex-1"></div>
            <select x-ref="sedeSel" x-model="sede" @change="cambioSede()" class="bg-black border border-ripper-line rounded-lg px-2 py-1.5 text-sm">
                @foreach ($sedes as $s)
                    <option value="{{ $s->id }}">{{ $s->nombre }}</option>
                @endforeach
            </select>
            <span class="flex items-center gap-1.5 text-xs" :class="agenteOnline ? 'text-green-400' : 'text-red-300'" :title="agenteOnline ? 'La PC del gimnasio está conectada' : 'La PC del gimnasio no se conecta hace más de 5 minutos'">
                <span class="w-2 h-2 rounded-full" :class="agenteOnline ? 'bg-green-400' : 'bg-red-400'"></span>
                <span x-text="agenteOnline ? 'Gym-Manager' : 'Sin conexión'"></span>
            </span>
            <button @click="abrirPuerta()" :disabled="puerta.enviando" class="flex items-center gap-2 bg-ripper text-black font-black rounded-lg px-3 py-1.5 text-sm disabled:opacity-60">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 11V7a4 4 0 118 0M5 11h14v10H5z"/></svg>
                <span x-text="puerta.texto || 'Abrir puerta'"></span>
            </button>
            @if ($esAdmin)
                <a href="{{ route('panel.sucesos') }}" class="text-xs text-neutral-400 border border-ripper-line rounded-lg px-2.5 py-1.5 hover:bg-ripper-card">Sucesos</a>
            @endif
            @unless ($esAdmin)
                <form method="POST" action="{{ route('logout') }}">@csrf
                    <button class="text-xs text-neutral-400 border border-ripper-line rounded-lg px-2.5 py-1.5 hover:bg-ripper-card">Salir</button>
                </form>
            @endunless
        </div>
    </header>

    {{-- ===================================================== SOCIOS ===================================================== --}}
    <main x-show="tab === 'socios'" class="flex-1 min-h-0 grid grid-cols-12 gap-3 p-3">

        {{-- ----- Buscador ----- --}}
        <section class="col-span-12 md:col-span-4 xl:col-span-3 min-h-0 flex flex-col bg-ripper-card border border-ripper-line rounded-2xl p-3">
            <div class="flex gap-2">
                <input x-model="q" @input.debounce.300ms="buscar()" data-lector placeholder="DNI, apellido o llavero" class="inp text-sm">
                <button @click="nuevo()" class="text-sm font-bold bg-ripper text-black rounded-lg px-3 shrink-0">+ Nuevo</button>
            </div>
            <div class="mt-2 flex-1 min-h-0 overflow-y-auto divide-y divide-ripper-line">
                <template x-for="s in lista" :key="s.dni">
                    <button @click="editar(s)" class="w-full text-left py-2 px-1 hover:bg-black rounded-lg flex items-center gap-2.5"
                            :class="modo === 'editar' && f.dni === s.dni && 'bg-black'">
                        <div class="w-9 h-9 rounded-full bg-ripper-line overflow-hidden shrink-0 flex items-center justify-center text-xs text-neutral-400">
                            <template x-if="s.foto_version"><img :src="urlFoto(s.dni, s.foto_version)" class="w-full h-full object-cover" alt=""></template>
                            <template x-if="!s.foto_version"><span x-text="(s.apellido || '?').slice(0, 1)"></span></template>
                        </div>
                        <div class="flex-1 min-w-0">
                            <div class="text-sm font-semibold truncate" x-text="(s.apellido || '') + ' ' + (s.nombre || '')"></div>
                            <div class="text-[11px] text-neutral-500 truncate" x-text="s.pendiente ? 'Cargándose en Gym-Manager…' : ('DNI ' + s.dni + ' · ' + (s.observacion || 'sin actividad'))"></div>
                        </div>
                        <span class="text-[11px] rounded-full px-2 py-0.5 shrink-0"
                              :class="s.vence && s.vence >= hoy ? 'bg-green-950/60 text-green-400' : 'bg-red-950/60 text-red-300'"
                              x-text="s.vence ? fmtCorto(s.vence) : '—'"></span>
                    </button>
                </template>
                <div x-show="!lista.length" class="py-6 text-center text-sm text-neutral-500" x-text="q ? 'Sin resultados' : 'Cargando…'"></div>
            </div>
            <div x-show="pendientes().length" class="mt-2 pt-2 border-t border-ripper-line space-y-1">
                <div class="lbl">Cargando en Gym-Manager</div>
                <template x-for="c in pendientes()" :key="c.id">
                    <div class="flex items-center gap-2 text-xs">
                        <span class="flex-1 truncate" x-text="tituloCambio(c)"></span>
                        <span class="rounded-full px-2 py-0.5" :class="estadoClase(c.estado)" x-text="estadoTexto(c)"></span>
                    </div>
                </template>
            </div>
        </section>

        {{-- ----- Ficha ----- --}}
        <section class="col-span-12 md:col-span-8 xl:col-span-9 min-h-0 overflow-y-auto bg-ripper-card border border-ripper-line rounded-2xl p-4">
            <form @submit.prevent="guardar()" class="flex flex-col gap-3">
                <div class="flex items-center gap-3">
                    <h2 class="font-black text-lg" x-text="modo === 'editar' ? 'Modificar socio' : 'Alta de socio'"></h2>
                    <span x-show="modo === 'editar'" class="text-xs rounded-full px-2.5 py-1"
                          :class="venceOriginal && venceOriginal >= hoy ? 'bg-green-950/60 text-green-400' : 'bg-red-950/60 text-red-300'"
                          x-text="venceOriginal ? (venceOriginal >= hoy ? 'Al día hasta ' : 'Vencido el ') + fmt(venceOriginal) : 'Sin vencimiento'"></span>
                    <span x-show="modo === 'editar' && clasesActuales !== null" class="text-xs rounded-full px-2.5 py-1 bg-neutral-800 text-neutral-300"
                          x-text="'Le quedan ' + clasesActuales + ' ingresos'"></span>
                    @if ($esAdmin)
                        <button type="button" @click="config.abierta = true" class="ml-auto text-xs text-neutral-400 border border-ripper-line rounded-lg px-2.5 py-1 hover:bg-black">Configurar actividades</button>
                    @endif
                </div>

                <div class="flex gap-4">
                    {{-- Foto --}}
                    <div class="w-36 shrink-0">
                        <div class="w-36 h-48 bg-black border border-ripper-line rounded-xl overflow-hidden relative flex items-center justify-center">
                            <video x-ref="video" x-show="camara.activa" autoplay playsinline muted class="w-full h-full object-cover"></video>
                            <img x-show="!camara.activa && (f.foto || fotoActual)" :src="f.foto || fotoActual" class="w-full h-full object-cover" alt="">
                            <div x-show="!camara.activa && !f.foto && !fotoActual" class="text-neutral-600 text-xs">Sin foto</div>
                            <div x-show="f.foto" class="absolute top-1.5 left-1.5 text-[10px] bg-ripper text-black font-bold rounded px-1.5">Nueva</div>
                        </div>
                        <canvas x-ref="lienzo" class="hidden"></canvas>
                        <button type="button" x-show="!camara.activa" @click="prenderCamara()" class="mt-1.5 w-full border border-ripper-line rounded-lg py-1.5 text-xs hover:bg-black"
                                x-text="f.foto || fotoActual ? 'Otra foto' : 'Prender cámara'"></button>
                        <button type="button" x-show="camara.activa" @click="sacarFoto()" class="mt-1.5 w-full bg-ripper text-black font-bold rounded-lg py-1.5 text-sm">Sacar foto</button>
                        <button type="button" x-show="camara.activa" @click="apagarCamara()" class="w-full text-xs text-neutral-400 py-1">Cancelar</button>
                        <div x-show="camara.error" class="mt-1 text-[11px] text-red-300" x-text="camara.error"></div>
                    </div>

                    {{-- Datos --}}
                    <div class="flex-1 grid grid-cols-6 gap-x-3 gap-y-2 content-start">
                        <div class="col-span-2">
                            <div class="lbl">DNI</div>
                            <input x-ref="dni" x-model="f.dni" :readonly="modo === 'editar'" inputmode="numeric" @input="f.dni = f.dni.replace(/\D/g, '')" @blur="buscarDni()"
                                   class="inp" :class="modo === 'editar' && 'text-neutral-400'">
                            <div x-show="err.dni" class="text-[11px] text-red-400" x-text="err.dni"></div>
                        </div>
                        <div class="col-span-2">
                            <div class="lbl">Apellido</div>
                            <input x-model="f.apellido" class="inp uppercase">
                            <div x-show="err.apellido" class="text-[11px] text-red-400" x-text="err.apellido"></div>
                        </div>
                        <div class="col-span-2">
                            <div class="lbl">Nombre</div>
                            <input x-model="f.nombre" class="inp uppercase">
                            <div x-show="err.nombre" class="text-[11px] text-red-400" x-text="err.nombre"></div>
                        </div>
                        <div class="col-span-2">
                            <div class="lbl">Teléfono</div>
                            <input x-model="f.telefono" inputmode="tel" class="inp">
                        </div>
                        <div class="col-span-4">
                            <div class="lbl">Mail</div>
                            <input x-model="f.mail" type="email" class="inp">
                            <div x-show="err.mail" class="text-[11px] text-red-400" x-text="err.mail"></div>
                        </div>
                        <div class="col-span-6">
                            <div class="lbl">Credencial de ingreso (llavero o tarjeta)</div>
                            <input x-ref="tarjeta" x-model="f.tarjeta" data-lector inputmode="numeric" autocomplete="off" maxlength="10"
                                   @keydown.enter.prevent="trasLlavero()" @input="f.tarjeta = f.tarjeta.replace(/\D/g, '').slice(0, 10)"
                                   placeholder="Hacé clic acá y apoyá el llavero en el lector"
                                   class="w-full bg-black border-2 rounded-lg px-3 py-1.5 text-xl font-mono tracking-widest focus:outline-none"
                                   :class="err.tarjeta ? 'border-red-700' : (f.tarjeta.length === 10 ? 'border-ripper' : 'border-ripper-line focus:border-ripper')">
                            <div class="text-[11px]" :class="err.tarjeta ? 'text-red-400' : 'text-neutral-500'"
                                 x-text="err.tarjeta || (f.tarjeta && f.tarjeta.length < 10 ? 'Faltan ' + (10 - f.tarjeta.length) + ' números' : 'La escribe el lector USB, o tipeá los 10 números impresos.')"></div>
                        </div>
                    </div>
                </div>

                {{-- Actividad y vencimiento --}}
                <div class="grid grid-cols-12 gap-x-3 gap-y-1 bg-black/40 border border-ripper-line rounded-xl p-3">
                    <div class="col-span-12 lg:col-span-4">
                        <div class="lbl">Actividad</div>
                        <select x-model.number="f.actividad_id" @change="alCambiarActividad()" class="inp">
                            <option value="">— Elegir —</option>
                            <template x-for="a in actividades" :key="a.id">
                                <option :value="a.id" x-text="a.nombre + (a.precio ? ' — ' + pesos(a.precio) : '')"></option>
                            </template>
                        </select>
                        <div x-show="err.actividad_id" class="text-[11px] text-red-400" x-text="err.actividad_id"></div>
                    </div>
                    <div class="col-span-4 lg:col-span-2">
                        <div class="lbl">Duración</div>
                        <div class="flex gap-1">
                            <input type="number" min="1" x-model.number="f.dur_n" @input="recalcularVence()" class="inp w-16 text-center px-1">
                            <select x-model="f.dur_unidad" @change="recalcularVence()" class="inp px-1">
                                <option value="meses">meses</option>
                                <option value="dias">días</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-span-4 lg:col-span-2">
                        <div class="lbl">Ingresos</div>
                        <input type="number" min="1" x-model="f.clases" placeholder="Libre" class="inp text-center">
                    </div>
                    <div class="col-span-4 lg:col-span-2">
                        <div class="lbl">Alta</div>
                        <input type="date" x-model="f.fecha_alta" @change="if (modo === 'nuevo') recalcularVence()" class="inp px-1.5">
                    </div>
                    <div class="col-span-4 lg:col-span-2">
                        <div class="lbl">Vence</div>
                        <input type="date" x-model="f.vence" class="inp px-1.5 font-bold text-ripper">
                        <div x-show="err.vence" class="text-[11px] text-red-400" x-text="err.vence"></div>
                    </div>
                    <div class="col-span-12 text-[11px] text-neutral-500" x-text="textoPlan()"></div>
                    <label x-show="modo === 'editar' && venceOriginal && f.vence && f.vence < venceOriginal" class="col-span-12 flex items-start gap-2 text-xs bg-amber-950/40 border border-amber-900 rounded-lg px-2.5 py-1.5">
                        <input type="checkbox" x-model="f.forzar_vence" class="mt-0.5">
                        <span>La fecha nueva es <b>anterior</b> al vencimiento actual (<span x-text="fmt(venceOriginal)"></span>). Marcá esto para acortarlo igual.</span>
                    </label>
                </div>

                {{-- Cobro --}}
                <div class="flex flex-wrap items-center gap-3 bg-black/40 border border-ripper-line rounded-xl px-3 py-2">
                    <label class="flex items-center gap-2 font-bold text-sm">
                        <input type="checkbox" x-model="c.registrar" @change="alCambiarCobro()" class="w-5 h-5 accent-yellow-400">
                        <span x-text="modo === 'editar' ? 'Cobrar renovación' : 'Cobrar cuota'"></span>
                    </label>
                    <template x-if="c.registrar">
                        <div class="flex flex-wrap items-center gap-3">
                            <div class="seg grid-cols-3 w-72">
                                <template x-for="m in [['efectivo','Efectivo'],['mp','Mercado Pago'],['mixto','Mixto']]" :key="m[0]">
                                    <button type="button" @click="cambiarMedio(m[0])" :class="c.medio === m[0] && 'on'" x-text="m[1]"></button>
                                </template>
                            </div>
                            <label x-show="c.medio !== 'mp'" class="flex items-center gap-1.5 text-sm"><span class="text-neutral-400">Efectivo $</span>
                                <input type="number" min="0" x-model.number="c.efectivo" @input="if (c.medio === 'mixto') c.mp = Math.max(0, precioActividad() - Number(c.efectivo || 0))" class="inp w-28"></label>
                            <label x-show="c.medio !== 'efectivo'" class="flex items-center gap-1.5 text-sm"><span class="text-neutral-400">MP $</span>
                                <input type="number" min="0" x-model.number="c.mp" class="inp w-28"></label>
                        </div>
                    </template>
                    <span x-show="c.registrar" class="ml-auto font-black text-ripper text-xl" x-text="pesos(totalCobro())"></span>
                    <div x-show="err.cobro" class="w-full text-[11px] text-red-400" x-text="err.cobro"></div>
                </div>

                {{-- Botones --}}
                <div class="flex flex-wrap items-center gap-2">
                    <button type="submit" :disabled="guardando" class="bg-ripper text-black font-black rounded-xl px-8 py-2.5 text-lg disabled:opacity-50"
                            x-text="guardando ? 'Guardando…' : (modo === 'editar' ? (c.registrar ? 'Guardar y cobrar' : 'Guardar cambios') : (c.registrar ? 'Dar de alta y cobrar' : 'Dar de alta'))"></button>
                    <button type="button" @click="nuevo()" class="border border-ripper-line rounded-xl px-4 py-2.5 hover:bg-black">Cancelar</button>
                    <button type="button" x-show="modo === 'editar' && !esPendiente" @click="abrirPase()" class="flex items-center gap-2 bg-green-700 hover:bg-green-600 text-white font-black rounded-xl px-4 py-2.5"
                            title="Se olvidó el llavero: abrir el molinete a su nombre">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 11V7a4 4 0 118 0M5 11h14v10H5z"/></svg>
                        Hacer pasar
                    </button>
                    <button type="button" x-show="modo === 'editar'" @click="baja.abierta = true" class="border border-red-900 text-red-300 rounded-xl px-4 py-2.5 hover:bg-red-950/40">Eliminar</button>
                    <div x-show="mensaje" class="flex-1 min-w-[16rem] text-sm rounded-lg px-3 py-2"
                         :class="mensajeOk ? 'bg-green-950/40 border border-green-900 text-green-300' : 'bg-red-950/40 border border-red-900 text-red-300'" x-text="mensaje"></div>
                </div>
            </form>

            {{-- ----- Historial de pagos ----- --}}
            <div x-show="modo === 'editar'" class="mt-5 border-t border-ripper-line pt-4">
                <div class="flex items-center gap-3">
                    <h3 class="font-black">Historial de pagos</h3>
                    <span class="text-xs text-neutral-500" x-text="pagos.cargando ? 'Cargando…' : pagos.cantidad + ' pagos · total ' + pesos(pagos.total)"></span>
                    <div class="seg grid-cols-3 w-64 ml-auto">
                        <template x-for="k in [['','Todo'],['cuota','Cuotas'],['producto','Productos']]" :key="k[0]">
                            <button type="button" @click="pagos.filtro = k[0]" :class="pagos.filtro === k[0] && 'on'" x-text="k[1]"></button>
                        </template>
                    </div>
                </div>
                <div class="mt-2 max-h-80 overflow-y-auto">
                    <table class="w-full text-sm">
                        <thead class="text-[11px] uppercase text-neutral-500 sticky top-0 bg-ripper-card">
                            <tr><th class="text-left py-1">Fecha</th><th class="text-left">Hora</th><th class="text-left">Concepto</th><th class="text-left">Medio</th><th class="text-right">Importe</th><th class="text-left pl-3">Cobró</th><th class="text-left">Sede</th></tr>
                        </thead>
                        <tbody class="divide-y divide-ripper-line">
                            <template x-for="(p, i) in pagosFiltrados()" :key="i">
                                <tr :class="(p.pendiente || !p.cobrado) && 'text-neutral-400'">
                                    <td class="py-1.5 tabular-nums" x-text="p.fecha ? fmt(p.fecha.slice(0, 10)) : '—'"></td>
                                    <td class="tabular-nums text-neutral-400" x-text="p.fecha && p.fecha.length > 10 && p.fecha.slice(11, 16) !== '00:00' ? p.fecha.slice(11, 16) : '—'"></td>
                                    <td class="truncate max-w-[14rem]">
                                        <span x-text="p.concepto"></span>
                                        <span x-show="p.tipo === 'producto'" class="text-[10px] text-neutral-500 ml-1">producto</span>
                                        <span x-show="!p.cobrado" class="text-[10px] text-amber-300 ml-1">no cobrado</span>
                                        <span x-show="p.pendiente" class="text-[10px] text-neutral-500 ml-1">cargando…</span>
                                    </td>
                                    <td :class="p.medio === 'mp' ? 'text-sky-400' : 'text-green-400'" x-text="p.medio === 'mp' ? 'MP' : 'Efectivo'"></td>
                                    <td class="text-right font-bold" x-text="pesos(p.importe)"></td>
                                    <td class="pl-3 text-xs text-neutral-500 truncate max-w-[8rem]" x-text="p.usuario || '—'"></td>
                                    <td class="text-xs text-neutral-500 truncate max-w-[8rem]" x-text="p.sede"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                    <div x-show="!pagos.cargando && !pagosFiltrados().length" class="py-6 text-center text-sm text-neutral-500">No hay pagos registrados para este DNI.</div>
                </div>
            </div>
        </section>
    </main>

    {{-- ===================================================== VENDER ===================================================== --}}
    <main x-show="tab === 'vender'" class="flex-1 min-h-0 grid grid-cols-12 gap-3 p-3">
        <section class="col-span-12 md:col-span-7 min-h-0 flex flex-col bg-ripper-card border border-ripper-line rounded-2xl p-3">
            <div class="flex gap-2">
                <input x-model="v.q" placeholder="Buscar producto o código (o escaneá con la pistola)" class="inp text-sm">
                <div class="seg grid-cols-3 shrink-0 w-64">
                    <template x-for="k in [['','Todos'],['productos','Productos'],['servicios','Servicios']]" :key="k[0]">
                        <button @click="v.cat = k[0]" :class="v.cat === k[0] && 'on'" x-text="k[1]"></button>
                    </template>
                </div>
            </div>
            <div class="mt-3 flex-1 min-h-0 overflow-y-auto grid grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4 gap-2 content-start">
                <template x-for="a in articulosFiltrados()" :key="a.codigo">
                    <button @click="agregar(a)" class="text-left bg-black border border-ripper-line rounded-xl p-2.5 hover:border-ripper active:scale-[.98] transition">
                        <div class="text-sm font-semibold leading-tight line-clamp-2 min-h-[2.5rem]" x-text="a.nombre"></div>
                        <div class="text-[10px] font-mono truncate" :class="a.barras.length ? 'text-neutral-600' : 'text-amber-600'"
                             x-text="a.barras.length ? a.barras.join(' · ') : 'sin código de barras'"></div>
                        <div class="mt-1 flex items-end justify-between">
                            <span class="font-black text-ripper" x-text="pesos(a.precio)"></span>
                            <span class="text-[11px]" :class="a.stock > 0 ? 'text-neutral-500' : 'text-red-400'" x-text="'stock ' + a.stock"></span>
                        </div>
                    </button>
                </template>
                <div x-show="!articulos.length" class="col-span-full py-8 text-center text-sm text-neutral-500">No hay productos cargados en Gym-Manager para esta sede.</div>
            </div>
        </section>

        <section class="col-span-12 md:col-span-5 min-h-0 flex flex-col bg-ripper-card border border-ripper-line rounded-2xl p-3">
            <div class="flex items-center justify-between">
                <h2 class="font-black text-lg">Venta</h2>
                <button x-show="v.carrito.length" @click="v.carrito = []" class="text-xs text-neutral-400">Vaciar</button>
            </div>
            <div class="mt-2 flex-1 min-h-0 overflow-y-auto divide-y divide-ripper-line">
                <template x-for="(it, i) in v.carrito" :key="it.codigo">
                    <div class="py-2 flex items-center gap-2 rounded-lg transition-colors" :class="v.flash === it.codigo && 'bg-ripper/20'">
                        <div class="flex-1 min-w-0">
                            <div class="text-sm font-semibold truncate" x-text="it.nombre"></div>
                            <div class="text-xs text-neutral-500" x-text="pesos(it.precio) + ' c/u'"></div>
                        </div>
                        <div class="flex items-center gap-1">
                            <button @click="it.cantidad > 1 ? it.cantidad-- : v.carrito.splice(i, 1)" class="w-7 h-7 rounded-lg bg-black border border-ripper-line">−</button>
                            <span class="w-7 text-center font-bold" x-text="it.cantidad"></span>
                            <button @click="it.cantidad < 50 && it.cantidad++" class="w-7 h-7 rounded-lg bg-black border border-ripper-line">+</button>
                        </div>
                        <div class="w-24 text-right font-bold" x-text="pesos(it.precio * it.cantidad)"></div>
                    </div>
                </template>
                <div x-show="!v.carrito.length" class="py-10 text-center text-sm text-neutral-500">Tocá un producto o escanealo con la pistola</div>
            </div>
            <div class="pt-3 border-t border-ripper-line space-y-2">
                <div class="flex items-end justify-between">
                    <span class="text-neutral-400">Total</span>
                    <span class="text-3xl font-black text-ripper" x-text="pesos(totalCarrito())"></span>
                </div>
                <div class="seg grid-cols-3">
                    <template x-for="m in [['efectivo','Efectivo'],['mp','Mercado Pago'],['mixto','Mixto']]" :key="m[0]">
                        <button type="button" @click="v.medio = m[0]" :class="v.medio === m[0] && 'on'" x-text="m[1]"></button>
                    </template>
                </div>
                <div x-show="v.medio === 'mixto'" class="flex items-center gap-2 text-sm">
                    <span class="text-neutral-400">Efectivo $</span>
                    <input type="number" min="0" x-model.number="v.efectivo" class="inp w-32">
                    <span class="text-neutral-400 ml-auto">MP</span>
                    <span class="font-bold" x-text="pesos(Math.max(0, totalCarrito() - Number(v.efectivo || 0)))"></span>
                </div>
                <div x-show="v.mensaje" class="text-sm rounded-lg px-3 py-2"
                     :class="v.mensajeOk ? 'bg-green-950/40 border border-green-900 text-green-300' : 'bg-red-950/40 border border-red-900 text-red-300'" x-text="v.mensaje"></div>
                <button @click="cobrarVenta()" :disabled="!v.carrito.length || v.enviando"
                        class="w-full bg-ripper text-black font-black rounded-xl py-3 text-lg disabled:opacity-40"
                        x-text="v.enviando ? 'Cobrando…' : 'Cobrar ' + pesos(totalCarrito())"></button>
            </div>
        </section>
    </main>

    {{-- ===================================================== CAJA ===================================================== --}}
    <main x-show="tab === 'caja'" class="flex-1 min-h-0 flex flex-col gap-3 p-3">
        <div class="shrink-0 flex flex-wrap items-center gap-3">
            <h2 class="font-black text-lg">Caja de hoy <span class="text-neutral-500 font-normal text-sm" x-text="fmt(hoy)"></span></h2>
            <span x-show="caja.mensaje" class="text-sm text-green-300" x-text="caja.mensaje"></span>
            <label class="flex items-center gap-2 text-sm text-neutral-300 ml-auto">
                <input type="checkbox" x-model="caja.soloMio" class="accent-yellow-400"> Solo lo que cobré yo
            </label>
            <button @click="cargarCaja()" class="text-sm border border-ripper-line rounded-lg px-3 py-1.5 hover:bg-ripper-card">Actualizar</button>
        </div>

        {{-- Totales --}}
        <div class="shrink-0 grid grid-cols-1 md:grid-cols-3 gap-3">
            <template x-for="g in [['cuota','Cuotas'],['producto','Productos'],['total','Total del día']]" :key="g[0]">
                <div class="bg-ripper-card border rounded-2xl px-4 py-3" :class="g[0] === 'total' ? 'border-ripper/60' : 'border-ripper-line'">
                    <div class="flex items-baseline justify-between">
                        <span class="lbl" x-text="g[1]"></span>
                        <span class="text-2xl font-black" :class="g[0] === 'total' ? 'text-ripper' : 'text-white'" x-text="pesos(totalCaja(g[0]).total)"></span>
                    </div>
                    <div class="mt-1 flex justify-between text-sm">
                        <span class="text-green-400" x-text="'Efectivo ' + pesos(totalCaja(g[0]).efectivo)"></span>
                        <span class="text-sky-400" x-text="'Mercado Pago ' + pesos(totalCaja(g[0]).mp)"></span>
                    </div>
                    <div class="text-[11px] text-neutral-500 mt-0.5" x-text="totalCaja(g[0]).cantidad + (g[0] === 'producto' ? ' unidades' : ' cobros')"></div>
                </div>
            </template>
        </div>

        <div class="flex-1 min-h-0 grid grid-cols-12 gap-3">
            {{-- Cuotas --}}
            <section class="col-span-12 lg:col-span-6 min-h-0 flex flex-col bg-ripper-card border border-ripper-line rounded-2xl p-3">
                <div class="font-bold mb-1">Cuotas</div>
                <div class="flex-1 min-h-0 overflow-y-auto">
                    <table class="w-full text-sm">
                        <thead class="text-[11px] uppercase text-neutral-500 sticky top-0 bg-ripper-card">
                            <tr><th class="text-left py-1">Hora</th><th class="text-left">Socio</th><th class="text-left">Actividad</th><th class="text-left">Medio</th><th class="text-right">Importe</th><th class="text-left pl-2">Cobró</th><th></th></tr>
                        </thead>
                        <tbody class="divide-y divide-ripper-line">
                            <template x-for="(m, i) in movsCaja('cuota')" :key="m.ref + i">
                                <tr :class="m.pendiente && 'text-neutral-400'">
                                    <td class="py-1.5" x-text="m.hora"></td>
                                    <td class="truncate max-w-[10rem]" x-text="m.socio"></td>
                                    <td class="truncate max-w-[10rem] text-neutral-400" x-text="m.concepto"></td>
                                    <td :class="m.medio === 'mp' ? 'text-sky-400' : 'text-green-400'" x-text="m.medio === 'mp' ? 'MP' : 'Efectivo'"></td>
                                    <td class="text-right font-bold" x-text="pesos(m.importe)"></td>
                                    <td class="pl-2 text-xs text-neutral-500 truncate max-w-[7rem]" x-text="quien(m)"></td>
                                    <td class="text-right">@if ($esAdmin)<button @click="pedirAnular(m)" title="Anular" class="text-neutral-500 hover:text-red-400 px-1">✕</button>@endif</td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                    <div x-show="!movsCaja('cuota').length" class="py-6 text-center text-sm text-neutral-500">Sin cuotas cobradas hoy</div>
                </div>
            </section>

            {{-- Productos --}}
            <section class="col-span-12 lg:col-span-6 min-h-0 flex flex-col bg-ripper-card border border-ripper-line rounded-2xl p-3">
                <div class="flex items-center justify-between mb-1">
                    <div class="font-bold">Productos</div>
                    <div class="seg grid-cols-2 w-52">
                        <button @click="caja.vista = 'detalle'" :class="caja.vista === 'detalle' && 'on'">Detalle</button>
                        <button @click="caja.vista = 'resumen'" :class="caja.vista === 'resumen' && 'on'">Por producto</button>
                    </div>
                </div>
                <div class="flex-1 min-h-0 overflow-y-auto">
                    <table x-show="caja.vista === 'detalle'" class="w-full text-sm">
                        <thead class="text-[11px] uppercase text-neutral-500 sticky top-0 bg-ripper-card">
                            <tr><th class="text-left py-1">Hora</th><th class="text-left">Producto</th><th class="text-left">Medio</th><th class="text-right">Importe</th><th class="text-left pl-2">Cobró</th><th></th></tr>
                        </thead>
                        <tbody class="divide-y divide-ripper-line">
                            <template x-for="(m, i) in movsCaja('producto')" :key="m.ref + i">
                                <tr :class="m.pendiente && 'text-neutral-400'">
                                    <td class="py-1.5" x-text="m.hora"></td>
                                    <td class="truncate max-w-[12rem]" x-text="m.concepto"></td>
                                    <td :class="m.medio === 'mp' ? 'text-sky-400' : 'text-green-400'" x-text="m.medio === 'mp' ? 'MP' : 'Efectivo'"></td>
                                    <td class="text-right font-bold" x-text="pesos(m.importe)"></td>
                                    <td class="pl-2 text-xs text-neutral-500 truncate max-w-[7rem]" x-text="quien(m)"></td>
                                    <td class="text-right">@if ($esAdmin)<button @click="pedirAnular(m)" title="Anular" class="text-neutral-500 hover:text-red-400 px-1">✕</button>@endif</td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                    <div x-show="caja.vista === 'resumen'" class="divide-y divide-ripper-line">
                        <template x-for="p in productosCaja()" :key="p.articulo">
                            <div class="py-1.5 flex items-center gap-2 text-sm">
                                <span class="w-8 text-center font-black text-ripper" x-text="p.cantidad"></span>
                                <span class="flex-1 truncate" x-text="p.articulo"></span>
                                <span class="text-xs text-green-400 w-24 text-right" x-text="pesos(p.efectivo)"></span>
                                <span class="text-xs text-sky-400 w-24 text-right" x-text="pesos(p.mp)"></span>
                                <span class="font-bold w-24 text-right" x-text="pesos(p.total)"></span>
                            </div>
                        </template>
                    </div>
                    <div x-show="!movsCaja('producto').length" class="py-6 text-center text-sm text-neutral-500">Sin productos vendidos hoy</div>
                </div>
            </section>
        </div>
    </main>

    {{-- ============ CONFIRMAR ANULACION (admin) ============ --}}
    <div x-show="caja.anular" class="fixed inset-0 z-50 bg-black/80 flex items-center justify-center p-4" @keydown.escape.window="caja.anular = null">
        <div class="bg-ripper-card border border-red-900 rounded-2xl p-5 max-w-md w-full" @click.outside="caja.anular = null">
            <div class="text-lg font-black text-red-300">¿Anular este movimiento?</div>
            <template x-if="caja.anular">
                <div class="mt-2 text-sm text-neutral-300 space-y-2">
                    <p><b x-text="caja.anular.concepto"></b> <span x-show="caja.anular.socio" x-text="'· ' + caja.anular.socio"></span> ·
                       <b x-text="pesos(caja.anular.importe)"></b> en <span x-text="caja.anular.medio === 'mp' ? 'Mercado Pago' : 'efectivo'"></span> · <span x-text="caja.anular.hora"></span></p>
                    <p>Se borra de la caja y de Gym-Manager.
                        <span x-show="caja.anular.tipo === 'producto'">El producto vuelve al stock.</span>
                        <span x-show="caja.anular.tipo === 'cuota'">El vencimiento del socio <b>no cambia</b>: si hace falta, corregilo en Socios.</span>
                        <span x-show="caja.anular.ref.startsWith('cambio:')">Si fue una venta o un cobro mixto, se anula entero.</span>
                    </p>
                </div>
            </template>
            <div class="mt-5 flex gap-2">
                <button @click="confirmarAnular()" :disabled="caja.anulando" class="flex-1 bg-red-700 hover:bg-red-600 text-white font-bold rounded-xl py-2.5 disabled:opacity-50">Sí, anular</button>
                <button @click="caja.anular = null" class="flex-1 border border-ripper-line rounded-xl py-2.5">No, volver</button>
            </div>
        </div>
    </div>

    {{-- ============ HACER PASAR (sin llavero) ============ --}}
    <div x-show="pase.abierta" class="fixed inset-0 z-50 bg-black/80 flex items-center justify-center p-4" @keydown.escape.window="cerrarPase()">
        <div class="bg-ripper-card border border-green-800 rounded-2xl p-5 max-w-md w-full" @click.outside="cerrarPase()">
            <div class="flex gap-4">
                <div class="w-20 h-24 rounded-xl bg-black overflow-hidden shrink-0 flex items-center justify-center text-3xl font-black text-neutral-600">
                    <template x-if="fotoActual"><img :src="fotoActual" class="w-full h-full object-cover" alt=""></template>
                    <template x-if="!fotoActual"><span x-text="(f.apellido || '?').slice(0, 1)"></span></template>
                </div>
                <div class="min-w-0">
                    <div class="text-lg font-black leading-tight" x-text="f.apellido + ' ' + f.nombre"></div>
                    <div class="text-sm text-neutral-400" x-text="'DNI ' + f.dni"></div>
                    <div class="text-sm mt-1" :class="venceOriginal && venceOriginal >= hoy ? 'text-green-400' : 'text-red-300'"
                         x-text="venceOriginal ? (venceOriginal >= hoy ? 'Al día hasta ' : 'Vencido el ') + fmt(venceOriginal) : 'Sin vencimiento'"></div>
                    <div x-show="clasesActuales !== null" class="text-sm" :class="clasesActuales > 0 ? 'text-neutral-300' : 'text-red-300'" x-text="'Le quedan ' + clasesActuales + ' ingresos'"></div>
                </div>
            </div>

            <div x-show="!venceOriginal || venceOriginal < hoy" class="mt-3 text-sm bg-red-950/40 border border-red-900 text-red-300 rounded-lg px-3 py-2">
                Tiene la cuota <b>vencida</b>. Si lo hacés pasar igual queda registrado en Sucesos a tu nombre.
            </div>
            <div x-show="clasesActuales !== null && clasesActuales <= 0" class="mt-3 text-sm bg-red-950/40 border border-red-900 text-red-300 rounded-lg px-3 py-2">
                No le quedan ingresos en su plan.
            </div>

            <label class="mt-4 flex items-start gap-2 text-sm">
                <input type="checkbox" x-model="pase.descontar" class="mt-0.5 w-4 h-4 accent-yellow-400">
                <span><b>Descontar 1 ingreso</b> de su plan
                    <span class="block text-xs text-neutral-500" x-text="clasesActuales !== null ? 'Queda en ' + Math.max(0, clasesActuales - 1) + ' ingresos.' : 'Su plan es libre: solo queda registrado el ingreso del día.'"></span>
                </span>
            </label>

            <div x-show="pase.texto" class="mt-3 text-sm rounded-lg px-3 py-2"
                 :class="pase.estado === 'error' ? 'bg-red-950/40 border border-red-900 text-red-300' : (pase.estado === 'aplicado' ? 'bg-green-950/40 border border-green-900 text-green-300' : 'bg-black border border-ripper-line text-neutral-300')"
                 x-text="pase.texto"></div>

            <div class="mt-5 flex gap-2">
                <button @click="confirmarPase()" x-show="pase.estado !== 'aplicado'" :disabled="pase.enviando" class="flex-1 bg-green-700 hover:bg-green-600 text-white font-black rounded-xl py-3 text-lg disabled:opacity-50"
                        x-text="pase.enviando ? 'Abriendo…' : 'Abrir puerta'"></button>
                <button @click="cerrarPase()" class="flex-1 border border-ripper-line rounded-xl py-3" x-text="pase.estado === 'aplicado' ? 'Listo' : 'Cancelar'"></button>
            </div>
            <div x-show="!agenteOnline" class="mt-2 text-[11px] text-red-300">La PC del gimnasio no está conectada: la puerta no se va a abrir.</div>
        </div>
    </div>

    {{-- ============ CONFIRMAR BAJA ============ --}}
    <div x-show="baja.abierta" class="fixed inset-0 z-50 bg-black/80 flex items-center justify-center p-4" @keydown.escape.window="baja.abierta = false">
        <div class="bg-ripper-card border border-red-900 rounded-2xl p-5 max-w-md w-full" @click.outside="baja.abierta = false">
            <div class="text-lg font-black text-red-300">¿Eliminar este socio?</div>
            <p class="mt-2 text-sm text-neutral-300">Se borra <b x-text="f.apellido + ' ' + f.nombre"></b> (DNI <span x-text="f.dni"></span>) de Gym-Manager y su llavero deja de abrir el molinete. Los cobros e ingresos anteriores quedan registrados.</p>
            <div class="mt-5 flex gap-2">
                <button @click="confirmarBaja()" :disabled="baja.enviando" class="flex-1 bg-red-700 hover:bg-red-600 text-white font-bold rounded-xl py-2.5 disabled:opacity-50">Sí, eliminar</button>
                <button @click="baja.abierta = false" class="flex-1 border border-ripper-line rounded-xl py-2.5">No, volver</button>
            </div>
        </div>
    </div>

    @if ($esAdmin)
    {{-- ============ CONFIGURAR ACTIVIDADES (admin) ============ --}}
    <div x-show="config.abierta" class="fixed inset-0 z-50 bg-black/80 flex items-center justify-center p-4" @keydown.escape.window="config.abierta = false">
        <div class="bg-ripper-card border border-ripper-line rounded-2xl p-5 max-w-3xl w-full max-h-[90vh] overflow-y-auto" @click.outside="config.abierta = false">
            <div class="flex items-center justify-between">
                <div class="text-lg font-black">Actividades</div>
                <button @click="config.abierta = false" class="text-neutral-400 text-xl leading-none">×</button>
            </div>
            <p class="text-xs text-neutral-500 mt-1">Duración: cuánto dura cada pago (en meses calendario o en días). Ingresos: cuántas veces puede entrar en ese período (vacío = libre). Los precios se cambian en Gym-Manager.</p>
            <table class="w-full text-sm mt-3">
                <thead class="text-[11px] uppercase text-neutral-500"><tr><th class="text-left py-1">Actividad</th><th class="text-right">Precio</th><th>Duración</th><th>Ingresos</th><th></th></tr></thead>
                <tbody class="divide-y divide-ripper-line">
                    <template x-for="a in actividades" :key="a.id">
                        <tr>
                            <td class="py-1.5 pr-2" x-text="a.nombre"></td>
                            <td class="text-right text-neutral-400 pr-3" x-text="pesos(a.precio)"></td>
                            <td class="text-center">
                                <div class="inline-flex gap-1">
                                    <input type="number" min="1" :value="a.meses || a.dias" @input="a._n = Number($event.target.value)" class="inp w-14 text-center px-1">
                                    <select @change="a._u = $event.target.value" class="inp w-24 px-1">
                                        <option value="meses" :selected="!!a.meses">meses</option>
                                        <option value="dias" :selected="!a.meses">días</option>
                                    </select>
                                </div>
                            </td>
                            <td class="text-center"><input type="number" min="1" :value="a.clases" @input="a._c = $event.target.value" placeholder="Libre" class="inp w-20 text-center"></td>
                            <td class="text-right"><button @click="guardarActividad(a)" class="text-xs font-bold bg-ripper text-black rounded-lg px-3 py-1.5">Guardar</button></td>
                        </tr>
                    </template>
                </tbody>
            </table>
            <div x-show="config.mensaje" class="mt-3 text-sm text-green-300" x-text="config.mensaje"></div>
        </div>
    </div>
    @endif

    {{-- ============ VENTA RÁPIDA (al escanear un producto fuera de "Vender") ============ --}}
    <div x-show="rapida.abierta" x-transition.opacity class="fixed inset-0 z-50 bg-black/70 flex items-center justify-center p-4" @keydown.escape.window="rapida.abierta && cerrarRapida()">
        <div class="bg-ripper-card border border-ripper rounded-2xl p-4 max-w-lg w-full max-h-[90vh] flex flex-col" @click.outside="cerrarRapida()">
            <div class="flex items-center justify-between">
                <h2 class="font-black text-lg">Venta rápida</h2>
                <button x-show="v.carrito.length" @click="v.carrito = []; v.mensaje = ''" class="text-xs text-neutral-400">Vaciar</button>
            </div>
            <div class="text-xs text-neutral-500">Seguí escaneando para sumar productos.</div>
            <div class="mt-2 flex-1 min-h-0 overflow-y-auto divide-y divide-ripper-line">
                <template x-for="(it, i) in v.carrito" :key="it.codigo">
                    <div class="py-2 px-1 flex items-center gap-2 rounded-lg transition-colors" :class="v.flash === it.codigo && 'bg-ripper/20'">
                        <div class="flex-1 min-w-0">
                            <div class="text-sm font-semibold truncate" x-text="it.nombre"></div>
                            <div class="text-xs text-neutral-500" x-text="pesos(it.precio) + ' c/u'"></div>
                        </div>
                        <div class="flex items-center gap-1">
                            <button @click="it.cantidad > 1 ? it.cantidad-- : v.carrito.splice(i, 1)" class="w-7 h-7 rounded-lg bg-black border border-ripper-line">−</button>
                            <span class="w-7 text-center font-bold" x-text="it.cantidad"></span>
                            <button @click="it.cantidad < 50 && it.cantidad++" class="w-7 h-7 rounded-lg bg-black border border-ripper-line">+</button>
                        </div>
                        <div class="w-24 text-right font-bold" x-text="pesos(it.precio * it.cantidad)"></div>
                    </div>
                </template>
                <div x-show="!v.carrito.length && !v.mensaje" class="py-6 text-center text-sm text-neutral-500">No hay productos.</div>
            </div>
            <div class="pt-3 mt-2 border-t border-ripper-line space-y-2">
                <div x-show="v.carrito.length" class="flex items-end justify-between">
                    <span class="text-neutral-400">Total</span>
                    <span class="text-3xl font-black text-ripper" x-text="pesos(totalCarrito())"></span>
                </div>
                <div x-show="v.carrito.length" class="seg grid-cols-3">
                    <template x-for="m in [['efectivo','Efectivo'],['mp','Mercado Pago'],['mixto','Mixto']]" :key="m[0]">
                        <button type="button" @click="v.medio = m[0]" :class="v.medio === m[0] && 'on'" x-text="m[1]"></button>
                    </template>
                </div>
                <div x-show="v.carrito.length && v.medio === 'mixto'" class="flex items-center gap-2 text-sm">
                    <span class="text-neutral-400">Efectivo $</span>
                    <input type="number" min="0" x-model.number="v.efectivo" class="inp w-32">
                    <span class="text-neutral-400 ml-auto">MP</span>
                    <span class="font-bold" x-text="pesos(Math.max(0, totalCarrito() - Number(v.efectivo || 0)))"></span>
                </div>
                <div x-show="v.mensaje" class="text-sm rounded-lg px-3 py-2"
                     :class="v.mensajeOk ? 'bg-green-950/40 border border-green-900 text-green-300' : 'bg-red-950/40 border border-red-900 text-red-300'" x-text="v.mensaje"></div>
                <div class="flex gap-2">
                    <button x-show="v.carrito.length" @click="cobrarVenta()" :disabled="v.enviando"
                            class="flex-1 bg-ripper text-black font-black rounded-xl py-3 text-lg disabled:opacity-40"
                            x-text="v.enviando ? 'Cobrando…' : 'Cobrar ' + pesos(totalCarrito())"></button>
                    <button @click="rapida.abierta = false; irTab('vender')" class="border border-ripper-line rounded-xl px-3 text-sm">Ir a Vender</button>
                    <button @click="cerrarRapida()" class="border border-ripper-line rounded-xl px-3 text-sm" x-text="v.carrito.length ? 'Después' : 'Cerrar'"></button>
                </div>
            </div>
        </div>
    </div>

    {{-- ============ CÓDIGO DE BARRAS NUEVO ============ --}}
    <div x-show="asignar.abierta" class="fixed inset-0 z-50 bg-black/80 flex items-center justify-center p-4" @keydown.escape.window="asignar.abierta = false">
        <div class="bg-ripper-card border border-amber-700 rounded-2xl p-4 max-w-lg w-full max-h-[90vh] flex flex-col" @click.outside="asignar.abierta = false">
            <h2 class="font-black text-lg">Código no encontrado</h2>
            <div class="text-sm text-neutral-400">El código <span class="font-mono text-ripper" x-text="asignar.barras"></span> no está cargado en ningún producto.
                Elegí a qué producto pertenece y queda guardado: la próxima vez se reconoce solo.</div>
            <input x-ref="asignarQ" x-model="asignar.q" placeholder="Buscar producto" class="inp text-sm mt-3">
            <div class="mt-2 flex-1 min-h-0 overflow-y-auto divide-y divide-ripper-line">
                <template x-for="a in articulosParaAsignar()" :key="a.codigo">
                    <button @click="confirmarBarras(a)" :disabled="asignar.enviando" class="w-full text-left py-2 px-1 hover:bg-black rounded-lg flex items-center gap-2">
                        <div class="flex-1 min-w-0">
                            <div class="text-sm font-semibold truncate" x-text="a.nombre"></div>
                            <div class="text-[10px] font-mono" :class="a.barras.length ? 'text-neutral-500' : 'text-amber-600'" x-text="a.barras.length ? 'ya tiene: ' + a.barras.join(' · ') : 'sin código'"></div>
                        </div>
                        <span class="font-bold text-ripper" x-text="pesos(a.precio)"></span>
                    </button>
                </template>
            </div>
            <div x-show="asignar.error" class="mt-2 text-sm bg-red-950/40 border border-red-900 text-red-300 rounded-lg px-3 py-2" x-text="asignar.error"></div>
            <button @click="asignar.abierta = false" class="mt-3 border border-ripper-line rounded-xl py-2">Cancelar</button>
        </div>
    </div>

    {{-- aviso chico al escanear --}}
    <div x-show="lectorAviso" x-transition.opacity class="fixed top-16 left-1/2 -translate-x-1/2 z-[60] bg-black border border-ripper text-sm rounded-xl px-4 py-2 shadow-lg" x-text="lectorAviso"></div>

    @include('panel._popup-ingresos')
</div>
@endsection

@push('scripts')
<script>
function recepcion() {
    const vacio = () => ({ dni: '', apellido: '', nombre: '', telefono: '', mail: '', actividad_id: '', dur_n: 1, dur_unidad: 'meses', clases: '',
                           fecha_alta: '', vence: '', tarjeta: '', forzar_vence: false, foto: null });
    const cobroVacio = () => ({ registrar: false, medio: 'efectivo', efectivo: 0, mp: 0 });
    const leer = k => { try { return localStorage.getItem(k); } catch (e) { return null; } };
    const guardarLocal = (k, v) => { try { localStorage.setItem(k, v); } catch (e) {} };
    const iso = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    const sumarDias = (s, n) => { const d = new Date(s + 'T12:00:00'); d.setDate(d.getDate() + n); return iso(d); };
    // Mes calendario: 10/12 + 1 mes = 10/01. 31/01 + 1 mes = 28/02 (último día si el mes es más corto)
    const sumarMeses = (s, n) => {
        const [y, m, d] = s.split('-').map(Number);
        const ult = new Date(y, m - 1 + n + 1, 0).getDate();
        return iso(new Date(y, m - 1 + n, Math.min(d, ult), 12));
    };

    return {
        tab: 'socios', sede: '', hoy: iso(new Date()), agenteOnline: false, timer: null,
        q: '', lista: [], cambios: [], actividades: [],
        modo: 'nuevo', f: vacio(), c: cobroVacio(), err: {}, venceOriginal: null, clasesActuales: null, fotoActual: null,
        guardando: false, mensaje: '', mensajeOk: true,
        camara: { activa: false, stream: null, error: '' },
        baja: { abierta: false, enviando: false },
        puerta: { enviando: false, texto: '', id: null },
        pase: { abierta: false, enviando: false, descontar: true, id: null, estado: '', texto: '' },
        pagos: { lista: [], total: 0, cantidad: 0, cargando: false, filtro: '', dni: null },
        esPendiente: false,
        config: { abierta: false, mensaje: '' },
        articulos: [], v: { q: '', cat: 'productos', flash: null, carrito: [], medio: 'efectivo', efectivo: 0, enviando: false, mensaje: '', mensajeOk: true },
        caja: { datos: null, soloMio: false, vista: 'detalle', anular: null, anulando: false, mensaje: '' },
        rapida: { abierta: false, timer: null },
        asignar: { abierta: false, barras: '', q: '', enviando: false, error: '' },
        lector: { buf: '', ultimo: 0, rapidas: 0, el: null, val: null },
        lectorAviso: '', lectorAvisoTimer: null,
        esAdmin: @json($esAdmin),
        usuario: @json(auth()->user()->name),

        iniciar() {
            const opciones = [...this.$refs.sedeSel.options].map(o => o.value);
            const guardada = leer('rg_sede_socios');
            this.sede = opciones.includes(guardada) ? guardada : (opciones[0] || '');
            const t = location.hash.replace('#', '');
            if (['socios', 'vender', 'caja'].includes(t)) this.tab = t;
            this.nuevo();
            this.cargarTodo();
            setInterval(() => { if (this.tab === 'caja') this.cargarCaja(); }, 20000);
            setInterval(() => this.cargarArticulos(), 300000);
            // Pistola de código de barras: escribe como un teclado muy rápido y termina con Enter.
            window.addEventListener('keydown', e => this.teclaLector(e), true);
        },
        cargarTodo() { this.cargarActividades(); this.buscar(); this.cargarCambios(); this.cargarArticulos(); this.cargarCaja(); },
        cambioSede() { guardarLocal('rg_sede_socios', this.sede); this.nuevo(); this.v.carrito = []; this.cargarTodo(); },
        irTab(t) {
            this.tab = t; history.replaceState(null, '', '#' + t);
            if (t === 'caja') this.cargarCaja();
            if (t === 'vender') this.rapida.abierta = false;   // el carrito es el mismo
            if (t !== 'socios') this.apagarCamara();
        },

        async api(url, opt = {}) {
            const r = await fetch(url, { headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, ...opt });
            const j = await r.json().catch(() => ({}));
            return { ok: r.ok, status: r.status, j };
        },
        qs(o) { return '?' + new URLSearchParams(o); },

        // ---------------------------------------------------------------- datos
        async cargarActividades() {
            const { ok, j } = await this.api('{{ route('panel.actividades') }}' + this.qs({ sede: this.sede }));
            if (ok) this.actividades = j.actividades;
        },
        async buscar() {
            if (!this.sede) return;
            const { ok, j } = await this.api('{{ route('panel.socios.buscar') }}' + this.qs({ sede: this.sede, q: this.q }));
            if (ok) { this.lista = j.socios; this.hoy = j.hoy; }
        },
        async cargarCambios() {
            clearTimeout(this.timer);
            if (this.sede) {
                const { ok, j } = await this.api('{{ route('panel.socios.cambios') }}' + this.qs({ sede: this.sede }));
                if (ok) {
                    const antes = Object.fromEntries(this.cambios.map(c => [c.id, c.estado]));
                    this.cambios = j.cambios;
                    this.agenteOnline = j.agente_online;
                    const terminados = this.cambios.filter(c => c.estado !== antes[c.id] && antes[c.id] && ['aplicado', 'error'].includes(c.estado));
                    if (terminados.some(c => c.tipo === 'socio' || c.tipo === 'baja')) this.buscar();
                    if (terminados.some(c => c.tipo === 'venta' || c.tipo === 'cobro')) { this.cargarCaja(); this.cargarArticulos(); }
                    this.seguirPuerta();
                    this.seguirPase();
                }
            }
            const activos = this.cambios.some(c => c.estado === 'pendiente' || c.estado === 'enviado');
            this.timer = setTimeout(() => this.cargarCambios(), activos ? 2000 : 15000);
        },
        pendientes() {
            const hace = Date.now() - 10 * 60000;
            return this.cambios.filter(c => c.estado !== 'aplicado' && c.estado !== 'cancelado' && new Date(c.created_at.replace(' ', 'T')).getTime() > hace).slice(0, 5);
        },

        // ---------------------------------------------------------------- ficha
        nuevo() {
            this.apagarCamara();
            this.modo = 'nuevo'; this.f = vacio(); this.c = cobroVacio(); this.err = {};
            this.venceOriginal = null; this.clasesActuales = null; this.fotoActual = null; this.esPendiente = false;
            this.f.fecha_alta = this.hoy;
            this.$nextTick(() => this.$refs.tarjeta && this.$refs.tarjeta.focus());
        },
        editar(s) {
            this.apagarCamara();
            this.modo = 'editar'; this.err = {}; this.mensaje = ''; this.c = cobroVacio();
            const act = this.actividades.find(a => a.nombre === (s.observacion || '').trim());
            this.f = { ...vacio(), dni: s.dni, apellido: s.apellido || '', nombre: s.nombre || '', telefono: s.telefono || '', mail: s.mail || '',
                       actividad_id: act ? act.id : '', fecha_alta: s.fecha_alta || this.hoy, vence: s.vence || '',
                       tarjeta: s.tarjeta && /^\d{10}$/.test(s.tarjeta) ? s.tarjeta : '' };
            if (act) this.ponerPlan(act);
            this.venceOriginal = s.vence || null;
            this.clasesActuales = s.por_clases && s.clases !== null ? s.clases : null;
            this.fotoActual = s.foto_version ? this.urlFoto(s.dni, s.foto_version) : null;
            this.esPendiente = !!s.pendiente;
            this.cargarPagos(s.dni);
        },
        async buscarDni() {
            if (this.modo !== 'nuevo' || this.f.dni.length < 6) return;
            const { ok, j } = await this.api('{{ route('panel.socios.buscar') }}' + this.qs({ sede: this.sede, q: this.f.dni }));
            const s = ok && j.socios.find(x => x.dni === this.f.dni);
            if (s) {
                const guardo = { tarjeta: this.f.tarjeta, foto: this.f.foto };
                this.editar(s);
                if (guardo.tarjeta) this.f.tarjeta = guardo.tarjeta;
                if (guardo.foto) this.f.foto = guardo.foto;
                this.mensaje = 'Ese DNI ya es socio: se cargaron sus datos.'; this.mensajeOk = true;
            }
        },
        trasLlavero() {
            // El lector manda ENTER después del número: no enviar el formulario
            if (this.f.tarjeta.length !== 10) return;
            const otro = this.lista.find(s => s.tarjeta === this.f.tarjeta && s.dni !== this.f.dni);
            this.err.tarjeta = otro ? 'Ese llavero ya lo tiene ' + otro.apellido + ' ' + otro.nombre + ' (DNI ' + otro.dni + ').' : '';
            if (this.modo === 'nuevo' && !this.f.dni) this.$refs.dni.focus(); else this.$refs.tarjeta.blur();
        },

        // ---------------------------------------------------------------- plan, vencimiento y cobro
        actividadSel() { return this.actividades.find(a => a.id === this.f.actividad_id) || null; },
        precioActividad() { const a = this.actividadSel(); return a ? a.precio : 0; },
        ponerPlan(a) {
            this.f.dur_n = a.meses || a.dias || 1;
            this.f.dur_unidad = a.meses ? 'meses' : 'dias';
            this.f.clases = a.clases ? String(a.clases) : '';
        },
        alCambiarActividad() {
            const a = this.actividadSel();
            if (!a) return;
            this.ponerPlan(a);
            if (a.precio > 0 && (this.modo === 'nuevo' || this.c.registrar)) { this.c.registrar = true; this.ponerImporte(); }
            this.recalcularVence();
        },
        alCambiarCobro() { if (this.c.registrar) { this.ponerImporte(); this.recalcularVence(); } },
        recalcularVence() {
            const n = Number(this.f.dur_n || 0);
            if (n < 1) return;
            let base;
            if (this.modo === 'nuevo') base = this.f.fecha_alta || this.hoy;
            else if (!this.c.registrar) return;   // modificar sin cobrar: no se toca el vencimiento
            else base = (this.venceOriginal && this.venceOriginal > this.hoy) ? this.venceOriginal : this.hoy;  // renovación: desde el vencimiento si está al día
            this.f.vence = this.f.dur_unidad === 'meses' ? sumarMeses(base, n) : sumarDias(base, n);
        },
        textoPlan() {
            if (!this.f.vence) return '';
            const ing = this.f.clases ? this.f.clases + ' ingresos' : 'ingresos libres';
            return 'Vence el ' + this.fmt(this.f.vence) + ' · ' + ing + (this.f.clases ? ' (o antes si los usa todos)' : '') + '. Se puede cambiar a mano.';
        },
        ponerImporte() {
            const p = this.precioActividad();
            if (this.c.medio === 'efectivo') { this.c.efectivo = p; this.c.mp = 0; }
            else if (this.c.medio === 'mp') { this.c.mp = p; this.c.efectivo = 0; }
            else { this.c.efectivo = Math.round(p / 2); this.c.mp = p - Math.round(p / 2); }
        },
        cambiarMedio(m) { this.c.medio = m; this.ponerImporte(); },
        totalCobro() {
            return (this.c.medio === 'mp' ? 0 : Number(this.c.efectivo || 0)) + (this.c.medio === 'efectivo' ? 0 : Number(this.c.mp || 0));
        },

        // ---------------------------------------------------------------- cámara
        async prenderCamara() {
            this.camara.error = '';
            try {
                this.camara.stream = await navigator.mediaDevices.getUserMedia({ video: { width: { ideal: 960 }, height: { ideal: 720 } }, audio: false });
                this.camara.activa = true;
                this.$nextTick(() => { this.$refs.video.srcObject = this.camara.stream; });
            } catch (e) {
                this.camara.error = 'No se pudo prender la cámara. Revisá que esté conectada y que el navegador tenga permiso.';
            }
        },
        sacarFoto() {
            const v = this.$refs.video, cv = this.$refs.lienzo;
            const w = v.videoWidth || 640, h = v.videoHeight || 480;
            const rw = Math.min(w, h * 3 / 4), rh = rw * 4 / 3;   // recorte 3:4 al centro
            cv.width = 600; cv.height = 800;
            cv.getContext('2d').drawImage(v, (w - rw) / 2, (h - rh) / 2, rw, rh, 0, 0, 600, 800);
            this.f.foto = cv.toDataURL('image/jpeg', 0.85);
            this.apagarCamara();
        },
        apagarCamara() {
            if (this.camara.stream) this.camara.stream.getTracks().forEach(t => t.stop());
            this.camara.stream = null; this.camara.activa = false;
        },
        urlFoto(dni, v) { return '{{ route('panel.socios.foto') }}' + this.qs({ sede: this.sede, dni, v }); },

        // ---------------------------------------------------------------- guardar / baja / puerta
        async guardar() {
            this.err = {}; this.mensaje = '';
            if (this.f.tarjeta && this.f.tarjeta.length !== 10) { this.err.tarjeta = 'La credencial tiene que tener 10 números.'; return; }
            this.guardando = true;
            const body = { sede_id: this.sede, dni: this.f.dni, apellido: this.f.apellido, nombre: this.f.nombre, telefono: this.f.telefono, mail: this.f.mail,
                           actividad_id: this.f.actividad_id || null, fecha_alta: this.f.fecha_alta, vence: this.f.vence, tarjeta: this.f.tarjeta,
                           clases: this.f.clases ? Number(this.f.clases) : null, forzar_vence: this.f.forzar_vence, foto: this.f.foto,
                           cobro: { registrar: this.c.registrar, medio: this.c.medio, efectivo: this.c.efectivo || 0, mp: this.c.mp || 0 } };
            const { ok, status, j } = await this.api('{{ route('panel.socios.guardar') }}', { method: 'POST', body: JSON.stringify(body) });
            this.guardando = false;
            if (ok) {
                const nombre = (this.f.apellido + ' ' + this.f.nombre).toUpperCase();
                const cobro = this.c.registrar ? ' Cobro de ' + this.pesos(this.totalCobro()) + '.' : '';
                this.q = ''; this.buscar();
                this.nuevo();
                this.mensajeOk = true;
                this.mensaje = nombre + ': guardado.' + cobro + (this.agenteOnline ? ' Se está cargando en Gym-Manager.' : ' Se carga en Gym-Manager cuando la PC del gimnasio se conecte.');
                this.cargarCambios(); this.cargarCaja();
            } else if (status === 422 && j.errors) {
                for (const k in j.errors) this.err[k.startsWith('cobro') ? 'cobro' : k] = j.errors[k][0];
                this.mensajeOk = false; this.mensaje = 'Revisá los datos marcados.';
            } else {
                this.mensajeOk = false; this.mensaje = status === 419 ? 'La sesión venció: recargá la página.' : 'No se pudo guardar. Probá de nuevo.';
            }
        },
        async confirmarBaja() {
            this.baja.enviando = true;
            const { ok } = await this.api('{{ route('panel.socios.baja') }}', { method: 'POST', body: JSON.stringify({ sede_id: this.sede, dni: this.f.dni }) });
            this.baja.enviando = false; this.baja.abierta = false;
            if (ok) {
                const nombre = this.f.apellido + ' ' + this.f.nombre;
                this.nuevo(); this.mensajeOk = true; this.mensaje = nombre + ': se elimina de Gym-Manager en unos segundos.';
                this.cargarCambios();
            } else { this.mensajeOk = false; this.mensaje = 'No se pudo eliminar. Probá de nuevo.'; }
        },
        async abrirPuerta() {
            this.puerta.enviando = true; this.puerta.texto = 'Abriendo…';
            const { ok, j } = await this.api('{{ route('panel.puerta') }}', { method: 'POST', body: JSON.stringify({ sede_id: this.sede }) });
            if (!ok) { this.puerta.enviando = false; this.puerta.texto = 'No se pudo'; setTimeout(() => this.puerta.texto = '', 3000); return; }
            this.puerta.id = j.id;
            this.cargarCambios();
        },
        seguirPuerta() {
            if (!this.puerta.id) return;
            const c = this.cambios.find(x => x.id === this.puerta.id);
            if (!c || c.estado === 'pendiente' || c.estado === 'enviado') return;
            this.puerta.texto = c.estado === 'aplicado' ? '¡Abierta!' : 'No abrió';
            this.puerta.id = null; this.puerta.enviando = false;
            setTimeout(() => this.puerta.texto = '', 3000);
        },

        // ---------------------------------------------------------------- hacer pasar (sin llavero)
        abrirPase() { this.pase = { abierta: true, enviando: false, descontar: true, id: null, estado: '', texto: '' }; },
        cerrarPase() { this.pase.abierta = false; },
        async confirmarPase() {
            this.pase.enviando = true; this.pase.estado = 'enviado'; this.pase.texto = 'Abriendo el molinete…';
            const { ok, status, j } = await this.api('{{ route('panel.socios.pasar') }}', { method: 'POST',
                body: JSON.stringify({ sede_id: this.sede, dni: this.f.dni, descontar: this.pase.descontar }) });
            if (!ok) {
                this.pase.enviando = false; this.pase.estado = 'error';
                this.pase.texto = status === 422 && j.errors ? Object.values(j.errors)[0][0] : 'No se pudo. Probá de nuevo.';
                return;
            }
            this.pase.id = j.id;
            this.cargarCambios();
        },
        seguirPase() {
            if (!this.pase.id) return;
            const c = this.cambios.find(x => x.id === this.pase.id);
            if (!c || c.estado === 'pendiente' || c.estado === 'enviado') return;
            this.pase.enviando = false; this.pase.id = null; this.pase.estado = c.estado;
            if (c.estado === 'aplicado') {
                this.pase.texto = '¡Puerta abierta! ' + (c.resultado || '');
                if (this.pase.descontar && this.clasesActuales !== null) this.clasesActuales = Math.max(0, this.clasesActuales - 1);
                this.buscar();
            } else {
                this.pase.texto = 'No abrió' + (c.resultado ? ': ' + c.resultado : '.');
            }
        },

        // ---------------------------------------------------------------- historial de pagos
        async cargarPagos(dni) {
            this.pagos = { lista: [], total: 0, cantidad: 0, cargando: true, filtro: this.pagos.filtro, dni };
            const { ok, j } = await this.api('{{ route('panel.socios.pagos') }}' + this.qs({ dni }));
            if (this.pagos.dni !== dni) return;   // ya eligio otro socio
            this.pagos.cargando = false;
            if (ok) { this.pagos.lista = j.pagos; this.pagos.total = j.total; this.pagos.cantidad = j.cantidad; }
        },
        pagosFiltrados() { return this.pagos.filtro ? this.pagos.lista.filter(p => p.tipo === this.pagos.filtro) : this.pagos.lista; },

        // ---------------------------------------------------------------- vender
        async cargarArticulos() {
            if (!this.sede) return;
            const { ok, j } = await this.api('{{ route('panel.articulos') }}' + this.qs({ sede: this.sede }));
            if (ok) this.articulos = j.articulos;
        },
        articulosFiltrados() {
            const q = this.v.q.trim().toUpperCase();
            return this.articulos.filter(a => (!this.v.cat || a.categoria === this.v.cat) && (!q || a.nombre.toUpperCase().includes(q) || a.barras.some(b => this.normBarras(b) === this.normBarras(q))));
        },
        agregar(a) {
            const it = this.v.carrito.find(x => x.codigo === a.codigo);
            if (it) { if (it.cantidad < 50) it.cantidad++; }
            else this.v.carrito.push({ codigo: a.codigo, nombre: a.nombre, precio: a.precio, cantidad: 1 });
            this.v.mensaje = '';
        },
        totalCarrito() { return this.v.carrito.reduce((t, it) => t + it.precio * it.cantidad, 0); },
        async cobrarVenta() {
            if (!this.v.carrito.length) return;
            this.v.enviando = true; this.v.mensaje = '';
            const body = { sede_id: this.sede, medio: this.v.medio, efectivo: this.v.efectivo || 0,
                           items: this.v.carrito.map(it => ({ codigo: it.codigo, cantidad: it.cantidad })) };
            const { ok, j } = await this.api('{{ route('panel.ventas') }}', { method: 'POST', body: JSON.stringify(body) });
            this.v.enviando = false;
            if (ok) {
                this.v.mensajeOk = true;
                this.v.mensaje = 'Cobrado ' + this.pesos(j.total) + (j.mp > 0 && j.efectivo > 0 ? ' (efectivo ' + this.pesos(j.efectivo) + ' + MP ' + this.pesos(j.mp) + ')' : (j.mp > 0 ? ' por Mercado Pago' : ' en efectivo')) + '.';
                this.v.carrito = []; this.v.efectivo = 0; this.v.medio = 'efectivo';
                this.cargarCambios(); this.cargarCaja();
                if (this.rapida.abierta) this.rapida.timer = setTimeout(() => { this.rapida.abierta = false; this.v.mensaje = ''; }, 2500);
            } else {
                this.v.mensajeOk = false;
                this.v.mensaje = j.errors ? Object.values(j.errors)[0][0] : 'No se pudo cobrar. Probá de nuevo.';
            }
        },

        // ---------------------------------------------------------------- pistola de código de barras
        teclaLector(e) {
            const L = this.lector, ahora = performance.now();
            const el = document.activeElement;
            if (e.ctrlKey || e.altKey || e.metaKey || (el && el.closest && el.closest('[data-lector]'))) { L.buf = ''; return; }
            const rapido = ahora - L.ultimo < 60;
            if (e.key === 'Enter' || e.key === 'Tab') {
                const codigo = L.buf.trim();
                const esLector = codigo.length >= 4 && rapido && L.rapidas >= codigo.length - 1;
                L.buf = '';
                if (!esLector) return;
                e.preventDefault(); e.stopPropagation();
                // lo que la pistola tipeó en un campo, se saca
                if (L.el && L.el.value !== L.val) { L.el.value = L.val; L.el.dispatchEvent(new Event('input', { bubbles: true })); }
                this.escaneado(codigo);
                return;
            }
            if (e.key.length !== 1) return;   // Shift, flechas, etc.
            if (!rapido || !L.buf) {
                L.buf = ''; L.rapidas = 0;
                L.el = el && ('value' in el) && el.tagName !== 'BUTTON' ? el : null;
                L.val = L.el ? L.el.value : null;
            } else {
                L.rapidas++;
            }
            L.buf += e.key; L.ultimo = ahora;
        },
        normBarras(s) { return String(s || '').trim().toUpperCase().replace(/^0+(?=.)/, ''); },
        buscarBarras(codigo) {
            const n = this.normBarras(codigo);
            return this.articulos.find(a => a.barras.some(b => this.normBarras(b) === n)) || null;
        },
        avisoLector(t) {
            this.lectorAviso = t; clearTimeout(this.lectorAvisoTimer);
            this.lectorAvisoTimer = setTimeout(() => this.lectorAviso = '', 2500);
        },
        async escaneado(codigo) {
            if (this.pase.abierta || this.baja.abierta || this.config.abierta || this.caja.anular) return;
            if (this.asignar.abierta) { this.asignar.barras = codigo; this.asignar.error = ''; return; }
            if (!this.articulos.length) await this.cargarArticulos();
            const a = this.buscarBarras(codigo);
            if (a) {
                if (this.v.mensaje && this.v.mensajeOk) this.v.mensaje = '';
                this.agregar(a);
                this.v.flash = a.codigo; setTimeout(() => { if (this.v.flash === a.codigo) this.v.flash = null; }, 800);
                if (this.tab !== 'vender') { clearTimeout(this.rapida.timer); this.rapida.abierta = true; }
                else this.avisoLector('+1 ' + a.nombre);
                return;
            }
            // 10 números sin producto: es un llavero. En Socios lo busca.
            if (/^\d{10}$/.test(codigo)) {
                if (this.tab === 'socios') { this.q = codigo; this.buscar(); }
                return;
            }
            this.asignar = { abierta: true, barras: codigo, q: '', enviando: false, error: '' };
            this.$nextTick(() => this.$refs.asignarQ && this.$refs.asignarQ.focus());
        },
        articulosParaAsignar() {
            const q = this.asignar.q.trim().toUpperCase();
            return this.articulos.filter(a => !q || a.nombre.toUpperCase().includes(q))
                .sort((x, y) => (x.barras.length > 0) - (y.barras.length > 0) || (x.categoria !== 'productos') - (y.categoria !== 'productos'));
        },
        async confirmarBarras(a) {
            this.asignar.enviando = true; this.asignar.error = '';
            const { ok, j } = await this.api('{{ route('panel.articulos.barras') }}', { method: 'POST',
                body: JSON.stringify({ sede_id: this.sede, codigo: a.codigo, barras: this.asignar.barras }) });
            this.asignar.enviando = false;
            if (!ok) { this.asignar.error = j.errors ? Object.values(j.errors)[0][0] : 'No se pudo guardar. Probá de nuevo.'; return; }
            const barras = this.asignar.barras;
            this.asignar.abierta = false;
            await this.cargarArticulos();
            // ahora ya se reconoce: se agrega como si lo hubiera escaneado
            if (this.buscarBarras(barras)) this.escaneado(barras);
            else this.agregar(a);
        },
        cerrarRapida() { this.rapida.abierta = false; if (!this.v.carrito.length) this.v.mensaje = ''; },

        // ---------------------------------------------------------------- caja
        async cargarCaja() {
            if (!this.sede) return;
            const { ok, j } = await this.api('{{ route('panel.caja') }}' + this.qs({ sede: this.sede }));
            if (ok) this.caja.datos = j;
        },
        movsCaja(tipo) {
            let m = this.caja.datos ? this.caja.datos.movimientos : [];
            if (this.caja.soloMio) m = m.filter(x => x.usuario === this.usuario);
            return tipo ? m.filter(x => x.tipo === tipo) : m;
        },
        totalCaja(tipo) {
            const t = { efectivo: 0, mp: 0, total: 0, cantidad: 0 };
            for (const m of this.movsCaja(tipo === 'total' ? null : tipo)) {
                t[m.medio] += m.importe; t.total += m.importe;
                if (m.cuenta) t.cantidad++;
            }
            return t;
        },
        productosCaja() {
            const r = {};
            for (const m of this.movsCaja('producto')) {
                const k = m.concepto.toUpperCase().trim();
                r[k] = r[k] || { articulo: m.concepto, cantidad: 0, efectivo: 0, mp: 0, total: 0 };
                if (m.cuenta) r[k].cantidad++;
                r[k][m.medio] += m.importe; r[k].total += m.importe;
            }
            return Object.values(r).sort((a, b) => b.cantidad - a.cantidad || b.total - a.total);
        },
        quien(m) { return (m.usuario || (m.origen === 'gym-manager' ? 'Gym-Manager' : '')) + (m.pendiente ? ' · cargando…' : ''); },
        pedirAnular(m) { this.caja.anular = m; },
        async confirmarAnular() {
            if (!this.caja.anular) return;
            this.caja.anulando = true;
            const { ok, j } = await this.api('{{ $esAdmin ? route('panel.caja.anular') : '' }}', { method: 'POST', body: JSON.stringify({ sede_id: this.sede, ref: this.caja.anular.ref }) });
            this.caja.anulando = false; this.caja.anular = null;
            this.caja.mensaje = ok ? j.mensaje : (j.errors ? Object.values(j.errors)[0][0] : 'No se pudo anular.');
            setTimeout(() => this.caja.mensaje = '', 5000);
            this.cargarCaja(); this.cargarCambios();
        },

        // ---------------------------------------------------------------- admin
        async guardarActividad(a) {
            const n = a._n || a.meses || a.dias || 1;
            const u = a._u || (a.meses ? 'meses' : 'dias');
            const clases = a._c !== undefined ? a._c : a.clases;
            const { ok, j } = await this.api('{{ $esAdmin ? route('panel.actividades.config') : '' }}', { method: 'POST',
                body: JSON.stringify({ sede_id: this.sede, actividad_id: a.id, meses: u === 'meses' ? n : null, dias: u === 'dias' ? n : null, clases: clases ? Number(clases) : null }) });
            if (ok) { this.actividades = j.actividades; this.config.mensaje = a.nombre + ': guardado.'; setTimeout(() => this.config.mensaje = '', 2500); }
            else { this.config.mensaje = 'No se pudo guardar ' + a.nombre + '.'; }
        },

        // ---------------------------------------------------------------- helpers
        fmt(d) { return d ? d.slice(8, 10) + '/' + d.slice(5, 7) + '/' + d.slice(0, 4) : ''; },
        fmtCorto(d) { return d ? d.slice(8, 10) + '/' + d.slice(5, 7) + '/' + d.slice(2, 4) : ''; },
        pesos(n) { return '$' + Number(n || 0).toLocaleString('es-AR', { maximumFractionDigits: 0 }); },
        tituloCambio(c) {
            const n = ((c.datos.apellido || '') + ' ' + (c.datos.nombre || '')).trim();
            switch (c.tipo) {
                case 'socio': return (c.accion === 'alta' ? 'Alta ' : 'Cambio ') + n;
                case 'cobro': return 'Cobro ' + this.pesos((c.datos.efectivo || 0) + (c.datos.mp || 0)) + ' ' + n;
                case 'venta': return 'Venta ' + this.pesos((c.datos.filas || []).reduce((t, f) => t + Number(f.p || 0), 0));
                case 'baja': return 'Baja DNI ' + c.dni;
                case 'foto': return 'Foto DNI ' + c.dni;
                case 'puerta': return c.accion === 'pase' ? 'Pasó ' + n : 'Abrir puerta';
                case 'anular': return 'Anular ' + (c.datos.descripcion || 'movimiento');
                default: return c.tipo;
            }
        },
        estadoTexto(c) {
            if (c.estado === 'aplicado') return c.tipo === 'puerta' ? 'Abierta' : 'Listo';
            if (c.estado === 'error') return 'Error' + (c.resultado ? ': ' + c.resultado : '');
            return { pendiente: 'Esperando', enviado: 'Cargando…', cancelado: 'Anulado' }[c.estado] || c.estado;
        },
        estadoClase(e) {
            return { pendiente: 'bg-neutral-800 text-neutral-300', enviado: 'bg-amber-950/60 text-amber-300',
                     aplicado: 'bg-green-950/60 text-green-400', error: 'bg-red-950/60 text-red-300 whitespace-normal' }[e] || 'bg-neutral-800';
        },
    };
}
</script>
@endpush
