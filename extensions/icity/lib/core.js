export const ICITY = 'https://icity.ge';
export const MAX_PHOTOS = 8;
export const PER_PAGE = 100;

const BRAND = 'მწარმოებელი';
const FIELDS = 'id,name,parent,type,sku,description,short_description,prices,images,categories,attributes,variations,is_in_stock';

export const LISTS = [
    {key: 'products', path: 'products', query: {catalog_visibility: 'catalog', orderby: 'id', order: 'asc', _fields: FIELDS}},
    {key: 'variations', path: 'products', query: {type: 'variation', orderby: 'id', order: 'asc', _fields: FIELDS}},
    {key: 'categories', path: 'products/categories', query: {_fields: 'id,name,parent'}},
];

export function listUrl(list, page) {
    const query = new URLSearchParams({...list.query, per_page: PER_PAGE, page});

    return `${ICITY}/wp-json/wc/store/v1/${list.path}?${query}`;
}

function slim(item) {
    return {
        id: item.id,
        name: item.name,
        parent: item.parent,
        type: item.type,
        sku: item.sku,
        description: item.description,
        short_description: item.short_description,
        prices: {
            price: item.prices?.price,
            regular_price: item.prices?.regular_price,
            currency_minor_unit: item.prices?.currency_minor_unit,
        },
        images: (item.images ?? []).map(image => image?.src).filter(Boolean),
        categories: (item.categories ?? []).map(category => category.id),
        attributes: item.attributes ?? [],
        variations: item.variations ?? [],
        is_in_stock: item.is_in_stock === true,
    };
}

export function priceOf(item) {
    const price = Number(item?.prices?.price) / 10 ** (Number(item?.prices?.currency_minor_unit) || 0);

    return Number.isFinite(price) && price > 0 ? price : 0;
}

function brandsOf(products) {
    return [...new Set(products
        .flatMap(product => product.attributes)
        .filter(attribute => attribute.name === BRAND)
        .flatMap(attribute => (attribute.terms ?? []).map(term => term.name)))];
}

function ancestors(ids, categories) {
    const found = {};

    for (const start of ids) {
        for (let id = start, depth = 0; categories.has(id) && !found[id] && depth < 10; depth++) {
            const {name, parent} = categories.get(id);
            found[id] = {name, parent};
            id = parent;
        }
    }

    return found;
}

export function buildRecords(lists, minPrice = 0) {
    const products = new Map(lists.products.map(slim).map(product => [product.id, product]));
    const categories = new Map(lists.categories.map(category => [category.id, category]));
    const brands = brandsOf([...products.values()]);
    const items = [
        ...[...products.values()].filter(product => product.type !== 'variable').map(product => ({item: product, parent: product})),
        ...lists.variations.map(slim).filter(variation => products.has(variation.parent)).map(variation => ({item: variation, parent: products.get(variation.parent)})),
    ];
    const counts = {priceless: 0, cheap: 0};
    const records = [];

    for (const {item, parent} of items) {
        const price = priceOf(item);

        if (!price) {
            counts.priceless++;
            continue;
        }

        if (price < minPrice) {
            counts.cheap++;
            continue;
        }

        const branded = parent.attributes.some(attribute => attribute.name === BRAND);

        records.push({
            source: 'icity',
            id: item.id,
            product: parent,
            variation: item === parent ? null : item,
            categories: ancestors(parent.categories, categories),
            brands: branded ? [] : brands,
        });
    }

    records.sort((a, b) => Number(inStock(b)) - Number(inStock(a)));

    return {records, counts};
}

export function inStock(record) {
    return (record.variation ?? record.product).is_in_stock;
}

export function photoUrls(record) {
    const own = record.variation?.images ?? [];
    const urls = [...new Set(own.length ? own : record.product.images)].slice(0, MAX_PHOTOS);

    return urls.filter((value) => {
        try {
            const url = new URL(value);

            return url.origin === ICITY && !url.username && !url.password;
        } catch {
            return false;
        }
    });
}
