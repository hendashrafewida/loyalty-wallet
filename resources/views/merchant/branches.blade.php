@extends('layouts.merchant')

@section('title', "الفروع و Geofencing - {$merchant->name}")

@push('head')
    <link
        rel="stylesheet"
        href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
        integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY="
        crossorigin=""
    >
    <script
        defer
        src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
        integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo="
        crossorigin=""
    ></script>
    <style>
        #branch-location-map { min-height: 300px; }
        .leaflet-container { font-family: inherit; }
    </style>
@endpush

@section('merchant_content')
@php
    $branchPickerData = [
        'latitude' => old('latitude'),
        'longitude' => old('longitude'),
        'radius' => old('geofence_radius', 100),
        'branches' => $branches->map(fn ($branch) => [
            'id' => $branch->id,
            'name' => $branch->name,
            'address' => $branch->address,
            'phone' => $branch->phone,
            'latitude' => $branch->latitude,
            'longitude' => $branch->longitude,
            'radius' => $branch->geofence_radius,
            'message' => $branch->relevant_text,
            'isActive' => $branch->is_active,
            'updateUrl' => route('merchant.branches.update', $branch),
            'deleteUrl' => route('merchant.branches.destroy', $branch),
        ])->values()->all(),
        'storeUrl' => route('merchant.branches.store'),
    ];
@endphp

<div
    class="space-y-6"
    x-data="branchLocationPicker()"
    x-init="init(@js($branchPickerData))"
>
    <div class="mx-auto max-w-5xl">
        <div class="mb-5 text-right">
            <div class="mb-2 text-xs font-bold text-indigo-600">الخطوة 5 من 6 · إعداد الفروع</div>
            <h1 class="text-2xl font-black">حددي مواقع فروعك</h1>
            <p class="mt-1 text-sm text-slate-500">اختاري موقع الفرع على الخريطة ليظهر كارت الولاء للعملاء القريبين منه.</p>
        </div>

        <div class="grid gap-6 lg:grid-cols-12">
            <div class="space-y-4 lg:col-span-8">
                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                        <div>
                            <h2 class="font-extrabold">موقع الفرع ونطاق التنبيه</h2>
                            <p class="mt-1 text-xs text-slate-500">انقري على الخريطة لتحديد موقع الفرع، أو استخدمي موقع جهازك الحالي.</p>
                        </div>
                        <button
                            type="button"
                            @click="useCurrentLocation()"
                            class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50"
                        >
                            استخدمي موقعي الحالي
                        </button>
                    </div>

                    <div class="relative">
                        <div id="branch-location-map" class="z-0 w-full bg-slate-100"></div>
                        <div
                            x-show="!mapReady"
                            class="pointer-events-none absolute inset-0 z-10 flex items-center justify-center bg-slate-100/80 px-5 text-center text-sm font-bold text-slate-500"
                        >
                            <span x-text="mapStatus || 'جارٍ تحميل الخريطة…'"></span>
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-3 bg-slate-50 px-5 py-3 text-xs">
                        <span class="font-bold text-slate-700">نطاق التنبيه لبطاقات Apple والويب</span>
                        <span class="rounded-full bg-emerald-100 px-3 py-1 font-extrabold text-emerald-700" x-text="`${radius || 100} متر`"></span>
                    </div>
                    <p class="px-5 py-3 text-[11px] leading-5 text-slate-500">
                        تنبيه Apple يظهر حسب إعدادات الجهاز. Google Wallet يحدد نطاقه بنفسه ويرسل التنبيه بعد البقاء قرب الفرع. بطاقة الويب تحتاج أن تظل صفحتها مفتوحة.
                        © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer" class="underline">OpenStreetMap</a>
                    </p>
                </section>

                <form
                    x-ref="branchForm"
                    method="POST"
                    action="{{ route('merchant.branches.store') }}"
                    class="space-y-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6"
                >
                    @csrf
                    <input x-ref="methodField" type="hidden" name="_method" value="PUT" disabled>
                    <input type="hidden" name="is_active" :value="isActive ? '1' : '0'">

                    <div class="flex items-center justify-between gap-3">
                        <h2 class="font-extrabold" x-text="editingBranchId ? 'تعديل بيانات الفرع' : 'أضيفي بيانات الفرع'"></h2>
                        <button
                            x-show="editingBranchId"
                            x-cloak
                            type="button"
                            @click="newBranch()"
                            class="text-xs font-bold text-slate-500 underline"
                        >
                            إلغاء التعديل
                        </button>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="branch-name" class="mb-1 block text-xs font-bold text-slate-600">اسم الفرع</label>
                            <input id="branch-name" type="text" name="name" x-model="name" required maxlength="120" placeholder="مثال: فرع الزمالك"
                                   class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                        </div>
                        <div>
                            <label for="branch-address" class="mb-1 block text-xs font-bold text-slate-600">العنوان</label>
                            <input id="branch-address" type="text" name="address" x-model="address" maxlength="255" placeholder="الشارع والمنطقة"
                                   class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="branch-search" class="mb-1 block text-xs font-bold text-slate-600">ابحثي عن المكان في Google Maps</label>
                            <div class="flex gap-2">
                                <input id="branch-search" type="search" x-model="searchQuery" placeholder="اسم الفرع أو المنطقة"
                                       class="min-w-0 flex-1 rounded-xl border border-slate-300 px-3 py-2.5 text-sm">
                                <button type="button" @click="searchGoogleMaps()" class="shrink-0 rounded-xl bg-slate-900 px-3 py-2 text-xs font-bold text-white">
                                    بحث
                                </button>
                            </div>
                        </div>
                        <div>
                            <label for="branch-map-link" class="mb-1 block text-xs font-bold text-slate-600">أو الصقي رابط الموقع من الخرائط</label>
                            <div class="flex gap-2">
                                <input id="branch-map-link" type="url" x-model="mapsUrl" dir="ltr" placeholder="https://maps.google.com/..."
                                       class="min-w-0 flex-1 rounded-xl border border-slate-300 px-3 py-2.5 text-left text-xs">
                                <button type="button" @click="selectFromMapsUrl()" class="shrink-0 rounded-xl border border-slate-300 px-3 py-2 text-xs font-bold text-slate-700">
                                    تحديد
                                </button>
                            </div>
                        </div>
                    </div>

                    <p role="status" aria-live="polite" x-show="locationStatus" x-text="locationStatus" class="text-xs font-bold text-indigo-600"></p>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="branch-latitude" class="mb-1 block text-xs font-bold text-slate-600">خط العرض (Latitude)</label>
                            <input id="branch-latitude" type="number" step="any" min="-90" max="90" name="latitude" x-model.number="latitude"
                                   @input="syncMapFromFields()" required dir="ltr"
                                   class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-left text-sm">
                        </div>
                        <div>
                            <label for="branch-longitude" class="mb-1 block text-xs font-bold text-slate-600">خط الطول (Longitude)</label>
                            <input id="branch-longitude" type="number" step="any" min="-180" max="180" name="longitude" x-model.number="longitude"
                                   @input="syncMapFromFields()" required dir="ltr"
                                   class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-left text-sm">
                        </div>
                    </div>

                    <div class="grid items-end gap-4 sm:grid-cols-2">
                        <div>
                            <div class="mb-1 flex items-center justify-between">
                                <label for="branch-radius" class="text-xs font-bold text-slate-600">نطاق التنبيه (متر)</label>
                                <span class="text-xs font-extrabold text-indigo-600" x-text="`${radius || 100} م`"></span>
                            </div>
                            <input type="range" min="50" max="2000" step="10" x-model.number="radius" @input="updateGeofence()"
                                   class="mb-2 w-full accent-indigo-600">
                            <input id="branch-radius" type="number" name="geofence_radius" x-model.number="radius" @input="updateGeofence()"
                                   min="50" max="2000" required
                                   class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm">
                        </div>
                        <div>
                            <label for="branch-phone" class="mb-1 block text-xs font-bold text-slate-600">هاتف الفرع</label>
                            <input id="branch-phone" type="text" name="phone" x-model="phone" maxlength="40" dir="ltr"
                                   class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm">
                        </div>
                    </div>

                    <div>
                        <label for="branch-message" class="mb-1 block text-xs font-bold text-slate-600">رسالة شاشة القفل لعملاء Apple</label>
                        <input id="branch-message" type="text" name="relevant_text" x-model="message" required maxlength="255"
                               placeholder="أهلاً بك! أنت قريب من فرعنا، مرّر كارتك واكسب ختماً"
                               class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                    </div>

                    <label class="flex items-center gap-2 text-xs font-bold text-slate-600">
                        <input type="checkbox" x-model="isActive" class="rounded">
                        تفعيل تنبيهات الموقع لهذا الفرع
                    </label>

                    <button
                        x-ref="submitButton"
                        type="submit"
                        :disabled="!hasCoordinates()"
                        class="w-full rounded-xl bg-emerald-600 py-3.5 text-sm font-extrabold text-white shadow-lg shadow-emerald-600/20 hover:bg-emerald-500 disabled:cursor-not-allowed disabled:opacity-50"
                        x-text="editingBranchId ? 'حفظ تعديلات الفرع' : 'حفظ الموقع وإضافة الفرع'"
                    ></button>
                </form>
            </div>

            <aside class="space-y-4 lg:col-span-4">
                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="mb-4 flex items-center justify-between gap-2">
                        <h2 class="font-extrabold">فروعك</h2>
                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-slate-600">
                            {{ $branches->count() }} / {{ $merchant->plan->max_branches }}
                        </span>
                    </div>

                    <div class="space-y-3">
                        <template x-for="branch in branches" :key="branch.id">
                            <article class="rounded-xl border border-slate-200 p-3.5">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2">
                                            <h3 class="truncate text-sm font-extrabold text-slate-900" x-text="branch.name"></h3>
                                            <span class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold"
                                                  :class="branch.isActive ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500'"
                                                  x-text="branch.isActive ? 'مفعّل' : 'متوقف'"></span>
                                        </div>
                                        <p class="mt-1 text-xs text-slate-500" x-text="branch.address || 'لم يضف عنوان'"></p>
                                        <p class="mt-1 text-[10px] text-slate-400" dir="ltr" x-text="`${branch.latitude}, ${branch.longitude} · ${branch.radius}m`"></p>
                                    </div>
                                    <a :href="`https://maps.google.com/?q=${branch.latitude},${branch.longitude}`" target="_blank" rel="noopener noreferrer"
                                       class="shrink-0 text-xs font-bold text-indigo-600 hover:underline">
                                        الخريطة
                                    </a>
                                </div>
                                <p class="mt-3 rounded-lg bg-indigo-50 px-3 py-2 text-[11px] leading-5 text-indigo-900" x-text="branch.message"></p>
                                <div class="mt-3 flex items-center justify-between">
                                    <button type="button" @click="editBranch(branch)" class="text-xs font-bold text-indigo-600 hover:underline">تعديل الفرع</button>
                                    <form :action="branch.deleteUrl" method="POST" @submit="return confirm('حذف هذا الفرع؟')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-xs font-bold text-rose-600 hover:underline">حذف</button>
                                    </form>
                                </div>
                            </article>
                        </template>
                        <p x-show="branches.length === 0" class="rounded-xl bg-slate-50 p-5 text-center text-xs text-slate-500">
                            لا توجد فروع بعد. أضيفي أول فرع بتحديد موقعه على الخريطة.
                        </p>
                    </div>
                </section>

                <section class="rounded-2xl border border-indigo-100 bg-indigo-50 p-4 text-xs leading-6 text-indigo-950">
                    <h2 class="mb-1 font-extrabold">كيف تصل التنبيهات؟</h2>
                    <p>Apple Wallet يعرض رسالة الفرع عند الاقتراب إذا كانت خدمات الموقع والتنبيهات مفعّلة.</p>
                    <p class="mt-2">Google Wallet يطلق تنبيه قرب الموقع بعد البقاء ضمن نطاق تحدده Google؛ لا يمكن ضبط هذا النطاق من لوحة التحكم.</p>
                    <p class="mt-2">كارت الويب يتطلب HTTPS وموافقة العميل، وتظل صفحة الكارت مفتوحة ليعمل تتبّع الموقع.</p>
                </section>
            </aside>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function branchLocationPicker() {
    return {
        map: null,
        marker: null,
        geofenceCircle: null,
        mapReady: false,
        mapStatus: '',
        locationStatus: '',
        branches: [],
        editingBranchId: null,
        storeUrl: '',
        latitude: '',
        longitude: '',
        radius: 100,
        name: '',
        address: '',
        phone: '',
        message: '',
        isActive: true,
        searchQuery: '',
        mapsUrl: '',

        init(config) {
            this.branches = config.branches;
            this.storeUrl = config.storeUrl;
            this.latitude = config.latitude === null || config.latitude === '' ? '' : Number(config.latitude);
            this.longitude = config.longitude === null || config.longitude === '' ? '' : Number(config.longitude);
            this.radius = Number(config.radius) || 100;

            if (!window.L) {
                this.mapStatus = 'تعذر تحميل الخريطة. يمكنك إدخال الإحداثيات يدويًا أو إعادة تحميل الصفحة.';
                return;
            }

            this.map = L.map('branch-location-map', { scrollWheelZoom: false }).setView([30.0444, 31.2357], 12);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap contributors'
            }).addTo(this.map);

            this.map.on('click', (event) => {
                this.setLocation(event.latlng.lat, event.latlng.lng);
            });
            this.mapReady = true;

            if (this.hasCoordinates()) {
                this.updateMapLocation(this.latitude, this.longitude, true);
            }

            this.$watch('radius', () => this.updateGeofence());
        },

        hasCoordinates() {
            return this.latitude !== '' && this.latitude !== null
                && this.longitude !== '' && this.longitude !== null
                && Number.isFinite(Number(this.latitude)) && Number.isFinite(Number(this.longitude))
                && Number(this.latitude) >= -90 && Number(this.latitude) <= 90
                && Number(this.longitude) >= -180 && Number(this.longitude) <= 180;
        },

        setLocation(latitude, longitude) {
            this.latitude = Number(Number(latitude).toFixed(7));
            this.longitude = Number(Number(longitude).toFixed(7));
            this.locationStatus = 'تم تحديد الموقع. يمكنك سحب الخريطة أو النقر لاختيار نقطة أخرى.';
            this.updateMapLocation(this.latitude, this.longitude, true);
        },

        updateMapLocation(latitude, longitude, panToLocation = false) {
            if (!this.map || !window.L) {
                return;
            }

            const point = [Number(latitude), Number(longitude)];
            if (!this.marker) {
                this.marker = L.circleMarker(point, {
                    radius: 8,
                    color: '#ffffff',
                    weight: 3,
                    fillColor: '#4f46e5',
                    fillOpacity: 1
                }).addTo(this.map);
            } else {
                this.marker.setLatLng(point);
            }

            if (!this.geofenceCircle) {
                this.geofenceCircle = L.circle(point, {
                    radius: Number(this.radius) || 100,
                    color: '#10b981',
                    weight: 2,
                    fillColor: '#10b981',
                    fillOpacity: 0.14
                }).addTo(this.map);
            } else {
                this.geofenceCircle.setLatLng(point);
            }

            this.updateGeofence();
            if (panToLocation) {
                this.map.setView(point, 16);
            }
        },

        syncMapFromFields() {
            if (this.hasCoordinates()) {
                this.updateMapLocation(this.latitude, this.longitude, false);
            }
        },

        updateGeofence() {
            if (this.geofenceCircle) {
                this.geofenceCircle.setRadius(Math.min(2000, Math.max(50, Number(this.radius) || 100)));
            }
        },

        useCurrentLocation() {
            if (!navigator.geolocation) {
                this.locationStatus = 'هذا المتصفح لا يدعم تحديد الموقع.';
                return;
            }

            this.locationStatus = 'جارٍ تحديد موقعك الحالي…';
            navigator.geolocation.getCurrentPosition(
                (position) => this.setLocation(position.coords.latitude, position.coords.longitude),
                (error) => {
                    this.locationStatus = error.code === error.PERMISSION_DENIED
                        ? 'تم رفض إذن الموقع. اسمحي به من إعدادات المتصفح أو اختاري الموقع على الخريطة.'
                        : 'تعذر تحديد موقعك الحالي. اختاري الموقع مباشرة على الخريطة.';
                },
                { enableHighAccuracy: true, timeout: 15000, maximumAge: 30000 }
            );
        },

        searchGoogleMaps() {
            const query = this.searchQuery.trim();
            if (!query) {
                this.locationStatus = 'اكتبي اسم الفرع أو المنطقة أولًا.';
                return;
            }

            window.open(
                `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(query)}`,
                '_blank',
                'noopener,noreferrer'
            );
            this.locationStatus = 'بعد فتح المكان في Google Maps، انسخي رابط المشاركة والصقيه في خانة رابط الخرائط.';
        },

        selectFromMapsUrl() {
            const value = this.mapsUrl.trim();
            const patterns = [
                /@(-?\d+(?:\.\d+)?),\s*(-?\d+(?:\.\d+)?)/,
                /!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/,
                /[?&](?:q|query|ll|center)=(-?\d+(?:\.\d+)?)(?:%2C|,|\s)+(-?\d+(?:\.\d+)?)/i,
                /^(-?\d+(?:\.\d+)?)[,\s]+(-?\d+(?:\.\d+)?)$/
            ];
            let coordinates = null;

            for (const pattern of patterns) {
                const match = value.match(pattern);
                if (match) {
                    coordinates = [Number(match[1]), Number(match[2])];
                    break;
                }
            }

            if (!coordinates || coordinates[0] < -90 || coordinates[0] > 90 || coordinates[1] < -180 || coordinates[1] > 180) {
                this.locationStatus = 'لم أجد إحداثيات في الرابط. استخدمي رابط مشاركة كاملًا أو حددي الموقع بالنقر على الخريطة.';
                return;
            }

            this.setLocation(coordinates[0], coordinates[1]);
        },

        editBranch(branch) {
            this.editingBranchId = branch.id;
            this.name = branch.name;
            this.address = branch.address || '';
            this.phone = branch.phone || '';
            this.latitude = Number(branch.latitude);
            this.longitude = Number(branch.longitude);
            this.radius = Number(branch.radius) || 100;
            this.message = branch.message || '';
            this.isActive = Boolean(branch.isActive);
            this.$refs.branchForm.action = branch.updateUrl;
            this.$refs.methodField.disabled = false;
            this.locationStatus = 'عدّلي الموقع بالنقر على الخريطة أو بتغيير الإحداثيات.';
            this.updateMapLocation(this.latitude, this.longitude, true);
            this.$nextTick(() => document.getElementById('branch-name').focus());
        },

        newBranch() {
            this.editingBranchId = null;
            this.name = '';
            this.address = '';
            this.phone = '';
            this.latitude = '';
            this.longitude = '';
            this.radius = 100;
            this.message = '';
            this.isActive = true;
            this.searchQuery = '';
            this.mapsUrl = '';
            this.locationStatus = '';
            this.$refs.branchForm.action = this.storeUrl;
            this.$refs.methodField.disabled = true;
            if (this.marker) {
                this.map.removeLayer(this.marker);
                this.marker = null;
            }
            if (this.geofenceCircle) {
                this.map.removeLayer(this.geofenceCircle);
                this.geofenceCircle = null;
            }
            if (this.map) {
                this.map.setView([30.0444, 31.2357], 12);
            }
        }
    };
}
</script>
@endpush
