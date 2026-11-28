import {
    Banknote,
    Briefcase,
    Car,
    CircleEllipsis,
    Gamepad2,
    Gift,
    HeartPulse,
    Receipt,
    ShoppingBag,
    Utensils,
} from 'lucide-react';

export function formatRupiah(value) {
    const num = Number(value) || 0;

    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(num);
}

export function formatTanggalIndonesia(dateStr, withWeekday = false) {
    if (!dateStr) {
        return '-';
    }

    const [year, month, day] = dateStr.split('-').map(Number);
    const date = new Date(year, (month || 1) - 1, day || 1);

    return new Intl.DateTimeFormat('id-ID', {
        ...(withWeekday ? { weekday: 'long' } : {}),
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    }).format(date);
}

export function formatHariIndonesia(dateStr) {
    if (!dateStr) {
        return '-';
    }

    const [year, month, day] = dateStr.split('-').map(Number);
    const date = new Date(year, (month || 1) - 1, day || 1);

    return new Intl.DateTimeFormat('id-ID', {
        weekday: 'long',
    }).format(date);
}

const ICON_MAP = {
    utensils: Utensils,
    car: Car,
    'shopping-bag': ShoppingBag,
    receipt: Receipt,
    'gamepad-2': Gamepad2,
    'heart-pulse': HeartPulse,
    'circle-ellipsis': CircleEllipsis,
    banknote: Banknote,
    gift: Gift,
    briefcase: Briefcase,
};

export function CategoryIcon({ name, className = 'h-4 w-4' }) {
    const IconComponent = ICON_MAP[name] || CircleEllipsis;

    return <IconComponent className={className} aria-hidden="true" />;
}
