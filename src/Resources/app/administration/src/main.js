/* Blokbay Crypto Tickets: "Crypto ticket split" tab of the product and summary per event in Orders > Crypto tickets. */

const { Component, Module, Mixin } = Shopware;

function blokbayApi() {
    const client = Shopware.Application.getContainer('init').httpClient;
    const headers = () => ({ Authorization: `Bearer ${Shopware.Service('loginService').getToken()}`, 'Content-Type': 'application/json' });
    return {
        get: (url) => client.get(url, { headers: headers() }).then((r) => r.data),
        post: (url, body) => client.post(url, body || {}, { headers: headers() }).then((r) => r.data),
        del: (url) => client.delete(url, { headers: headers() }).then((r) => r.data),
    };
}

const INPUT = 'width: 100%; padding: 8px 10px; border: 1px solid #d1d9e0; border-radius: 4px; font-size: 14px; box-sizing: border-box';

Component.override('sw-product-detail', {
    template: `{% block sw_product_detail_content_tabs_additional %}{% parent %}
<sw-tabs-item class="sw-product-detail__tab-blokbay-tickets" :route="{ name: 'sw.product.detail.blokbayTickets', params: { id: $route.params.id } }" :title="$t('blokbay-tickets.tab')">{{ $t('blokbay-tickets.tab') }}</sw-tabs-item>
{% endblock %}`,
});

Component.register('blokbay-tickets-product-tab', {
    template: `
<div class="blokbay-tickets-product-tab">
    <mt-card :title="$t('blokbay-tickets.tab')" :is-loading="loading">
        <p style="margin-bottom: 8px">{{ $t('blokbay-tickets.intro') }}</p>
        <p style="margin-bottom: 16px; color: #52667a; font-size: 13px">{{ $t('blokbay-tickets.limits') }}</p>
        <div v-if="splitState === 'off'" style="background: #fff7e6; border: 1px solid #f5c26b; padding: 10px 12px; border-radius: 4px; margin-bottom: 16px">{{ $t('blokbay-tickets.splitOff') }}</div>
        <div v-if="inherited && !hasOwn" style="background: #eef6ff; border: 1px solid #9ec5f8; padding: 10px 12px; border-radius: 4px; margin-bottom: 16px">{{ $t('blokbay-tickets.inherited', { event: inherited.event || inherited.product }) }}</div>
        <div v-if="errors.length" style="background: #fdecec; border: 1px solid #f19d9d; padding: 10px 12px; border-radius: 4px; margin-bottom: 16px">
            <strong>{{ $t('blokbay-tickets.notSaved') }}</strong>
            <ul style="margin: 6px 0 0 18px"><li v-for="(e, i) in errors" :key="i">{{ rowLabel(e.row) }}: {{ errorText(e.code) }}</li></ul>
        </div>
        <div style="margin-bottom: 16px">
            <label style="font-weight: 600; display: block; margin-bottom: 4px">{{ $t('blokbay-tickets.eventName') }}</label>
            <input v-model="form.event" type="text" maxlength="120" :style="input">
            <small style="color: #52667a">{{ $t('blokbay-tickets.eventHelp') }}</small>
        </div>
        <table style="width: 100%; border-collapse: collapse; font-size: 14px">
            <thead>
                <tr style="text-align: left">
                    <th style="padding: 6px 4px; width: 26%"></th>
                    <th style="padding: 6px 4px; width: 22%">{{ $t('blokbay-tickets.name') }}</th>
                    <th style="padding: 6px 4px">{{ $t('blokbay-tickets.wallet') }}</th>
                    <th style="padding: 6px 4px; width: 12%">{{ $t('blokbay-tickets.share') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td style="padding: 6px 4px"><strong>{{ $t('blokbay-tickets.organizer') }}</strong></td>
                    <td style="padding: 6px 4px"><input v-model="form.organizerName" type="text" maxlength="80" :style="input"></td>
                    <td style="padding: 6px 4px"><input v-model="form.organizerWallet" type="text" :placeholder="$t('blokbay-tickets.mainEmpty')" spellcheck="false" :style="input"></td>
                    <td style="padding: 6px 4px">{{ $t('blokbay-tickets.rest', { pct: rest }) }}</td>
                </tr>
                <tr v-for="(p, i) in form.partners" :key="i">
                    <td style="padding: 6px 4px">{{ $t('blokbay-tickets.partner', { n: i + 1 }) }}</td>
                    <td style="padding: 6px 4px"><input v-model="p.name" type="text" maxlength="80" :style="input"></td>
                    <td style="padding: 6px 4px"><input v-model="p.wallet" type="text" placeholder="0x..." spellcheck="false" :style="input"></td>
                    <td style="padding: 6px 4px"><input v-model="p.share" type="text" inputmode="decimal" :style="input"></td>
                </tr>
            </tbody>
        </table>
        <div style="margin-top: 16px; display: flex; gap: 8px">
            <mt-button variant="primary" :disabled="saving" @click="save">{{ $t('blokbay-tickets.save') }}</mt-button>
            <mt-button v-if="hasOwn" variant="secondary" :disabled="saving" @click="remove">{{ $t('blokbay-tickets.remove') }}</mt-button>
        </div>
    </mt-card>
</div>`,
    mixins: [Mixin.getByName('notification')],
    data() {
        return { loading: false, saving: false, errors: [], inherited: null, hasOwn: false, splitState: '', input: INPUT, form: this.emptyForm() };
    },
    computed: {
        productId() {
            return this.$route.params.id;
        },
        rest() {
            let sum = 0;
            this.form.partners.forEach((p) => {
                const v = parseFloat(String(p.share || '').replace(',', '.'));
                if (!Number.isNaN(v) && v > 0) {
                    sum += Math.round(v * 100);
                }
            });
            const r = (10000 - sum) / 100;
            return r < 0 ? 0 : Number(r.toFixed(2));
        },
    },
    watch: {
        productId() {
            this.load();
        },
    },
    created() {
        this.load();
    },
    methods: {
        emptyForm() {
            return { event: '', organizerName: '', organizerWallet: '', partners: [1, 2, 3, 4, 5, 6].map(() => ({ name: '', wallet: '', share: '' })) };
        },
        fill(own) {
            const f = this.emptyForm();
            if (own) {
                f.event = own.event || '';
                f.organizerName = own.organizerName || '';
                f.organizerWallet = own.organizerWallet || '';
                (own.partners || []).forEach((p, i) => { if (i < 6) { f.partners[i] = { name: p.name, wallet: p.wallet, share: p.share }; } });
            }
            this.form = f;
            this.hasOwn = !!own;
        },
        load() {
            if (!this.productId) {
                return;
            }
            this.loading = true;
            blokbayApi().get(`_action/blokbay-tickets/shares/${this.productId}`)
                .then((d) => { this.fill(d.own); this.inherited = d.inherited; this.splitState = d.splitState || ''; this.errors = []; })
                .finally(() => { this.loading = false; });
        },
        save() {
            this.saving = true;
            this.errors = [];
            blokbayApi().post(`_action/blokbay-tickets/shares/${this.productId}`, this.form)
                .then((d) => { this.fill(d.own); this.createNotificationSuccess({ message: this.$t('blokbay-tickets.saved') }); })
                .catch((e) => { this.errors = (e.response && e.response.data && e.response.data.errors) || [{ row: 0, code: 'other' }]; })
                .finally(() => { this.saving = false; });
        },
        remove() {
            this.saving = true;
            blokbayApi().del(`_action/blokbay-tickets/shares/${this.productId}`)
                .then(() => { this.fill(null); this.createNotificationSuccess({ message: this.$t('blokbay-tickets.saved') }); })
                .finally(() => { this.saving = false; });
        },
        rowLabel(row) {
            return row === 0 ? this.$t('blokbay-tickets.organizer') : this.$t('blokbay-tickets.partnerShort', { n: row });
        },
        errorText(code) {
            const known = ['wallet_empty', 'wallet_checksum', 'wallet_format', 'duplicate', 'share', 'sum', 'too_many'];
            return this.$t(`blokbay-tickets.err.${known.includes(code) ? code : 'other'}`);
        },
    },
});

Component.register('blokbay-tickets-summary', {
    template: `
<sw-page class="blokbay-tickets-summary">
    <template #smart-bar-header><h2>{{ $t('blokbay-tickets.summary.title') }}</h2></template>
    <template #content>
        <div style="padding: 24px; max-width: 1200px">
            <mt-card :title="$t('blokbay-tickets.summary.title')" :is-loading="loading">
                <div v-if="splitState === 'off'" style="background: #fff7e6; border: 1px solid #f5c26b; padding: 10px 12px; border-radius: 4px; margin-bottom: 16px">{{ $t('blokbay-tickets.splitOff') }}</div>
                <label style="display: inline-flex; gap: 8px; align-items: center; margin-bottom: 12px">{{ $t('blokbay-tickets.summary.period') }}
                    <select v-model="days" @change="load" style="padding: 6px 8px; border: 1px solid #d1d9e0; border-radius: 4px">
                        <option :value="30">{{ $t('blokbay-tickets.summary.d30') }}</option>
                        <option :value="90">{{ $t('blokbay-tickets.summary.d90') }}</option>
                        <option :value="365">{{ $t('blokbay-tickets.summary.d365') }}</option>
                        <option :value="0">{{ $t('blokbay-tickets.summary.all') }}</option>
                    </select>
                </label>
                <p style="color: #52667a; font-size: 13px; margin-bottom: 12px">{{ $t('blokbay-tickets.summary.note') }}</p>
                <p v-if="data.limited"><em>{{ $t('blokbay-tickets.limit', { n: 2000 }) }}</em></p>
                <p v-if="!loading && currencies.length === 0">{{ $t('blokbay-tickets.summary.empty') }}</p>
                <div v-for="cur in currencies" :key="cur" style="margin-bottom: 24px">
                    <h3 style="margin: 8px 0">{{ cur }}</h3>
                    <table style="width: 100%; border-collapse: collapse; font-size: 14px">
                        <thead>
                            <tr style="text-align: left; border-bottom: 1px solid #d1d9e0">
                                <th style="padding: 8px">{{ $t('blokbay-tickets.col.event') }}</th>
                                <th style="padding: 8px">{{ $t('blokbay-tickets.col.tickets') }}</th>
                                <th style="padding: 8px">{{ $t('blokbay-tickets.col.orders') }}</th>
                                <th style="padding: 8px">{{ $t('blokbay-tickets.col.revenue') }}</th>
                                <th style="padding: 8px">{{ $t('blokbay-tickets.col.shares') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="ev in data.currencies[cur]" :key="ev.key" style="border-bottom: 1px solid #eef1f4; vertical-align: top">
                                <td style="padding: 8px"><strong>{{ ev.name }}</strong></td>
                                <td style="padding: 8px">{{ ev.qty }}</td>
                                <td style="padding: 8px">{{ ev.orders }}</td>
                                <td style="padding: 8px">{{ ev.gross }} {{ cur }}</td>
                                <td style="padding: 8px">
                                    <div v-for="p in ev.parts" :key="p.wallet || 'main'" style="margin-bottom: 4px">
                                        <strong>{{ who(p) }}</strong>:
                                        <span v-if="p.hasAuto">{{ $t('blokbay-tickets.paidOnPayment', { amount: p.auto + ' ' + cur }) }}</span><span v-if="p.hasAuto && p.hasManual">, </span>
                                        <span v-if="p.hasManual" style="color: #c4410c">{{ $t('blokbay-tickets.toPay', { amount: p.manual + ' ' + cur }) }}</span>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-if="reasons.length" style="margin-top: 8px">
                    <strong>{{ $t('blokbay-tickets.summary.reasons') }}</strong>
                    <ul style="margin: 6px 0 0 18px"><li v-for="r in reasons" :key="r.code">{{ reasonText(r.code) }} ({{ r.count }})</li></ul>
                </div>
            </mt-card>
        </div>
    </template>
</sw-page>`,
    data() {
        return { loading: false, days: 90, data: { currencies: {}, reasons: {}, limited: false, main: '', mainName: '' }, splitState: '' };
    },
    computed: {
        currencies() {
            return Object.keys(this.data.currencies || {});
        },
        reasons() {
            return Object.keys(this.data.reasons || {}).map((code) => ({ code, count: this.data.reasons[code] }));
        },
    },
    created() {
        this.load();
    },
    methods: {
        load() {
            this.loading = true;
            blokbayApi().get(`_action/blokbay-tickets/summary?days=${this.days}`)
                .then((d) => { this.data = d; this.splitState = d.splitState || ''; })
                .finally(() => { this.loading = false; });
        },
        who(p) {
            const main = this.data.mainName || this.$t('blokbay-tickets.mainWallet');
            if (!p.wallet) {
                return p.name && p.name !== main ? `${p.name} (${main})` : main;
            }
            const short = `${p.wallet.slice(0, 6)}...${p.wallet.slice(-4)}`;
            return p.name ? `${p.name} (${short})` : short;
        },
        reasonText(code) {
            const known = ['split_unavailable', 'main_wallet', 'too_many', 'amount', 'min', 'one_wallet', 'blocked'];
            return this.$t(`blokbay-tickets.reason.${known.includes(code) ? code : (code === 'rest' ? 'min' : 'other')}`);
        },
    },
});

Module.register('blokbay-tickets', {
    type: 'plugin',
    name: 'blokbay-tickets',
    title: 'blokbay-tickets.menu',
    description: 'blokbay-tickets.summary.title',
    color: '#A092F0',
    icon: 'regular-products',
    routeMiddleware(next, currentRoute) {
        const name = 'sw.product.detail.blokbayTickets';
        if (currentRoute.name === 'sw.product.detail' && currentRoute.children.every((r) => r.name !== name)) {
            currentRoute.children.push({
                name,
                path: '/sw/product/detail/:id?/blokbay-tickets',
                component: 'blokbay-tickets-product-tab',
                meta: { parentPath: 'sw.product.index', privilege: 'product.viewer' },
            });
        }
        next(currentRoute);
    },
    routes: {
        summary: { component: 'blokbay-tickets-summary', path: 'summary', meta: { privilege: 'order.viewer' } },
    },
    navigation: [{
        id: 'blokbay-tickets',
        label: 'blokbay-tickets.menu',
        color: '#A092F0',
        path: 'blokbay.tickets.summary',
        parent: 'sw-order',
        position: 101,
        privilege: 'order.viewer',
    }],
});
