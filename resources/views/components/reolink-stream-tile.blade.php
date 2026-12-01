@props([
    'camera',
    'isHero' => false,
    'context' => 'cameras',
    'aspectLandscape' => false,
])

@if ($isHero)
    <div
        wire:key="reolink-{{ $context }}-hero-{{ $camera['id'] }}"
        wire:ignore
        x-data="reolinkStreamTile(@js($camera))"
        :data-two-way-active="twoWayActive ? 'true' : 'false'"
        class="relative w-full h-full min-h-0 rounded-3xl border border-sky-400/60 bg-black overflow-clip flex flex-col justify-between shadow-[0_0_24px_rgba(14,165,233,0.16)]"
    >
        {{-- Video / Stream / Snapshot Layer --}}
        <div class="absolute inset-0 w-full h-full bg-black flex items-center justify-center overflow-clip">
            <img
                x-show="snapshotSrc && (mode === 'snapshot' || ((mode === 'connecting' || mode === 'webrtc' || mode === 'video') && !videoReady))"
                :src="snapshotSrc"
                :alt="cameraName"
                @load="onSnapshotLoaded()"
                x-on:error="onSnapshotError()"
                class="absolute inset-0 block w-full h-full object-contain bg-black"
            />

            <video
                x-ref="videoEl"
                x-show="mode === 'webrtc' || mode === 'connecting'"
                @loadeddata="onVideoElementReady($event, 'webrtc')"
                @playing="onVideoElementReady($event, 'webrtc')"
                autoplay
                playsinline
                muted
                :class="videoReady ? 'opacity-100' : 'opacity-0'"
                class="relative z-[1] block w-full h-full object-contain bg-black transition-opacity duration-200"
            ></video>

            <template x-if="mode === 'video' && activeVideoUrl">
                <video
                    x-ref="mp4VideoEl"
                    :src="activeVideoUrl"
                    @loadeddata="onVideoElementReady($event, 'video')"
                    @playing="onVideoElementReady($event, 'video')"
                    x-on:error="onVideoElementError()"
                    autoplay
                    playsinline
                    :muted="audioMuted"
                    :class="videoReady ? 'opacity-100' : 'opacity-0'"
                    class="relative z-[1] block w-full h-full object-contain bg-black transition-opacity duration-200"
                ></video>
            </template>

            <template x-if="mode === 'mjpeg' && activeVideoUrl">
                <img
                    :src="activeVideoUrl"
                    :alt="cameraName"
                    class="relative z-[1] block w-full h-full object-contain bg-black"
                />
            </template>

            <div
                x-show="mode === 'unconfigured' || (mode === 'connecting' && !snapshotSrc)"
                class="absolute inset-0 z-[2] flex flex-col items-center justify-center gap-3 bg-gray-900/95 text-center p-6"
            >
                <x-kiosk-icon icon="video-camera" class="h-16 w-16 text-sky-300" />
                <p class="text-xl font-bold tracking-widest uppercase text-white [text-wrap:balance]">
                    {{ $camera['name'] }}
                </p>
                <p class="text-sm font-semibold tracking-wider uppercase text-gray-300" x-text="statusText"></p>
            </div>
        </div>

        {{-- Top Camera Info Bar --}}
        <div class="relative z-10 flex items-center justify-between gap-3 bg-gradient-to-b from-black/90 via-black/60 to-transparent px-4 py-3">
            <div class="flex items-center gap-3 min-w-0">
                @if ($camera['role'] === 'doorbell')
                    <span class="shrink-0 rounded-xl bg-amber-950/90 border border-amber-400/70 px-3 py-1 text-xs font-bold uppercase tracking-wider text-amber-300">
                        Deurbel
                    </span>
                @else
                    <span class="shrink-0 rounded-xl bg-sky-950/90 border border-sky-400/70 px-3 py-1 text-xs font-bold uppercase tracking-wider text-sky-300">
                        Tuin
                    </span>
                @endif
                <span class="truncate text-lg font-bold tracking-wide text-white">
                    {{ $camera['name'] }}
                </span>
            </div>

            <span
                :class="twoWayActive
                    ? 'bg-emerald-950/90 border-emerald-400 text-emerald-300 animate-pulse'
                    : 'bg-gray-900/90 border-gray-600 text-gray-100'"
                class="shrink-0 inline-flex items-center gap-2 rounded-full border px-3.5 py-1 text-xs font-bold uppercase tracking-wider"
            >
                <span
                    :class="twoWayActive ? 'bg-emerald-400' : (mode === 'unconfigured' ? 'bg-amber-400' : 'bg-flashy')"
                    class="h-2.5 w-2.5 rounded-full"
                ></span>
                <span x-text="statusText"></span>
            </span>
        </div>

        {{-- Bottom Intercom & Audio Controls --}}
        <div class="relative z-10 bg-gradient-to-t from-black/95 via-black/75 to-transparent px-4 py-3 space-y-2">
            <p
                x-show="micError"
                x-text="micError"
                class="rounded-xl border border-amber-400/70 bg-amber-950/95 px-4 py-2 text-sm font-semibold text-amber-200 [text-wrap:pretty]"
            ></p>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2.5">
                    @if ($camera['supportsTwoWayAudio'])
                        <button
                            type="button"
                            @click="toggleTwoWayAudio()"
                            :class="twoWayActive
                                ? 'bg-emerald-500 text-black border-emerald-300 shadow-[0_0_22px_rgba(16,185,129,0.5)]'
                                : 'bg-flashy/20 text-flashy border-flashy/60 shadow-[0_0_16px_rgba(0,255,204,0.15)] active:bg-flashy active:text-black'"
                            class="inline-flex items-center gap-2.5 rounded-2xl border px-5 py-3 text-sm font-bold uppercase tracking-wider transition-all cursor-pointer active:scale-95"
                        >
                            <x-kiosk-icon icon="microphone" class="h-5 w-5 shrink-0" />
                            <span x-text="twoWayActive ? 'Stop 2-Weg Audio (Spreek nu)' : 'Start 2-Weg Audio'">
                                Start 2-Weg Audio
                            </span>
                        </button>
                    @endif

                    <button
                        type="button"
                        @click="toggleMute()"
                        :class="audioMuted
                            ? 'bg-gray-900 text-gray-200 border-gray-600'
                            : 'bg-sky-500/25 text-sky-200 border-sky-400/70'"
                        class="inline-flex items-center gap-2 rounded-2xl border px-4 py-3 text-sm font-bold uppercase tracking-wider transition-colors cursor-pointer active:bg-gray-800"
                    >
                        <span x-text="audioMuted ? 'Geluid Uit' : 'Geluid Aan'">Geluid Uit</span>
                    </button>
                </div>

                <button
                    type="button"
                    @click="connect(false)"
                    class="rounded-2xl border border-gray-600 bg-gray-900 px-4 py-3 text-sm font-semibold uppercase tracking-wider text-gray-200 active:bg-gray-800 cursor-pointer"
                >
                    Herverbind
                </button>
            </div>
        </div>
    </div>
@else
    <button
        type="button"
        wire:key="reolink-{{ $context }}-sub-btn-{{ $camera['id'] }}"
        wire:click="focusCamera({{ $camera['id'] }})"
        @class([
            'group relative block w-full rounded-2xl border border-gray-700 bg-black overflow-clip text-left transition-all hover:border-sky-400/80 active:scale-95 cursor-pointer',
            'aspect-video' => $aspectLandscape,
            'h-full min-h-0' => ! $aspectLandscape,
        ])
    >
        <div
            wire:ignore
            x-data="reolinkStreamTile(@js($camera))"
            class="absolute inset-0 overflow-clip bg-black"
        >
            <img
                x-show="snapshotSrc && (mode === 'snapshot' || ((mode === 'connecting' || mode === 'webrtc' || mode === 'video') && !videoReady))"
                :src="snapshotSrc"
                :alt="cameraName"
                @load="onSnapshotLoaded()"
                x-on:error="onSnapshotError()"
                class="absolute inset-0 block w-full h-full object-contain bg-black"
            />

            <video
                x-ref="videoEl"
                x-show="mode === 'webrtc' || mode === 'connecting'"
                @loadeddata="onVideoElementReady($event, 'webrtc')"
                @playing="onVideoElementReady($event, 'webrtc')"
                autoplay
                playsinline
                muted
                :class="videoReady ? 'opacity-100' : 'opacity-0'"
                class="relative z-[1] block w-full h-full object-contain bg-black transition-opacity duration-200"
            ></video>

            <template x-if="mode === 'video' && activeVideoUrl">
                <video
                    x-ref="mp4VideoEl"
                    :src="activeVideoUrl"
                    @loadeddata="onVideoElementReady($event, 'video')"
                    @playing="onVideoElementReady($event, 'video')"
                    x-on:error="onVideoElementError()"
                    autoplay
                    playsinline
                    muted
                    :class="videoReady ? 'opacity-100' : 'opacity-0'"
                    class="relative z-[1] block w-full h-full object-contain bg-black transition-opacity duration-200"
                ></video>
            </template>

            <template x-if="mode === 'mjpeg' && activeVideoUrl">
                <img
                    :src="activeVideoUrl"
                    :alt="cameraName"
                    class="relative z-[1] block w-full h-full object-contain bg-black"
                />
            </template>

            <div
                x-show="mode === 'unconfigured' || (mode === 'connecting' && !snapshotSrc)"
                class="absolute inset-0 z-[2] flex flex-col items-center justify-center gap-1.5 bg-gray-900/95 p-2 text-center"
            >
                <x-kiosk-icon icon="video-camera" class="h-7 w-7 text-sky-300" />
                <span class="text-[11px] font-bold uppercase tracking-wider text-gray-300" x-text="statusText"></span>
            </div>

            <div class="absolute inset-x-0 bottom-0 z-[3] flex items-center justify-between gap-2 bg-gradient-to-t from-black/95 via-black/75 to-transparent px-3 py-2">
                <span class="truncate text-xs font-bold text-white">
                    {{ $camera['name'] }}
                </span>
                <span class="shrink-0 rounded-lg bg-gray-950/90 border border-flashy/50 px-1.5 py-0.5 text-[11px] font-bold uppercase tracking-wider text-flashy">
                    Vergroot
                </span>
            </div>
        </div>
    </button>
@endif
