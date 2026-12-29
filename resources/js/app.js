import Alpine from '@alpinejs/csp';
import {
    createIcons,
    Moon,
    Sun,
    Menu,
    X,
    ChevronsUpDown,
    ArrowRight,
    ArrowUpRight,
    ArrowLeft,
    ChevronRight,
    LogOut,
    ShieldCheck,
    Hash,
    ScanLine,
    QrCode,
    BadgeCheck,
    Clock3,
    LockKeyhole,
    CircleAlert,
    FileText,
    Download,
    Share2,
    LayoutDashboard,
    Award,
    CirclePlus,
    Users,
    PanelsTopLeft,
    FileUp,
    ChartNoAxesColumn,
    Folder,
    Sparkles,
    Building2,
    Tags,
    PenLine,
    Mail,
    Inbox,
    UserCog,
    ListFilter,
    Send,
    Settings,
    Plus,
    Ban,
    CalendarDays,
} from 'lucide';
const icons = {
    Moon,
    Sun,
    Menu,
    X,
    ChevronsUpDown,
    ArrowRight,
    ArrowUpRight,
    ArrowLeft,
    ChevronRight,
    LogOut,
    ShieldCheck,
    Hash,
    ScanLine,
    QrCode,
    BadgeCheck,
    Clock3,
    LockKeyhole,
    CircleAlert,
    FileText,
    Download,
    Share2,
    LayoutDashboard,
    Award,
    CirclePlus,
    Users,
    PanelsTopLeft,
    FileUp,
    ChartNoAxesColumn,
    Folder,
    Sparkles,
    Building2,
    Tags,
    PenLine,
    Mail,
    Inbox,
    UserCog,
    ListFilter,
    Send,
    Settings,
    Plus,
    Ban,
    CalendarDays,
};
createIcons({ icons });
const $ = (s) => document.querySelector(s);
const pref = 'credential-theme:' + document.documentElement.dataset.portalPath;
let theme = document.documentElement.dataset.colorMode;
try {
    theme = localStorage.getItem(pref) || theme;
} catch {}
document.documentElement.classList.toggle(
    'dark',
    theme === 'dark' || (theme === 'system' && matchMedia('(prefers-color-scheme:dark)').matches),
);
Alpine.data('portal', () => ({
    open: false,
    get rail() {
        return this.open ? 'expanded' : '';
    },
    toggle() {
        this.open = !this.open;
    },
    close() {
        this.open = false;
    },
    theme() {
        const dark = document.documentElement.classList.toggle('dark');
        try {
            localStorage.setItem(pref, dark ? 'dark' : 'light');
        } catch {}
    },
}));
Alpine.data('scanner', () => {
    let stream,
        timer,
        reading = false;
    const stop = () => {
        clearInterval(timer);
        stream?.getTracks().forEach((t) => t.stop());
        stream = null;
    };
    return {
        entry: true,
        get camera() {
            return !this.entry;
        },
        status: '',
        init() {
            window.addEventListener('pagehide', stop);
            if (location.hash === '#scan') this.$nextTick(() => this.scan());
        },
        manual() {
            this.entry = true;
            stop();
        },
        async read(src, w, h) {
            if (!w || !h || reading) return false;
            reading = true;
            try {
                const scale = Math.min(1, 1800 / Math.max(w, h)),
                    cv = document.createElement('canvas');
                cv.width = w * scale;
                cv.height = h * scale;
                const ctx = cv.getContext('2d', { willReadFrequently: true });
                ctx.drawImage(src, 0, 0, cv.width, cv.height);
                const frame = ctx.getImageData(0, 0, cv.width, cv.height),
                    { default: decode } = await import('jsqr');
                const qr = decode(frame.data, frame.width, frame.height);
                if (!qr || this.entry) return false;
                const u = new URL(qr.data);
                const prefix = document.documentElement.dataset.portalPath + '/c/';
                if (
                    u.origin !== location.origin ||
                    !u.pathname.startsWith(prefix) ||
                    !/^[0-9a-f]{64}$/.test(u.pathname.slice(prefix.length))
                )
                    throw new Error();
                stop();
                location.assign(u.pathname);
                return true;
            } catch {
                this.status = 'This QR code is not a verification link for this portal.';
                return true;
            } finally {
                reading = false;
            }
        },
        async scan() {
            if (!this.entry) return;
            this.entry = false;
            this.status = 'Allow camera access to scan the code.';
            try {
                const video = this.$refs.video;
                stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: { ideal: 'environment' } },
                });
                if (this.entry) {
                    stop();
                    return;
                }
                video.srcObject = stream;
                await video.play();
                this.status = 'Hold the QR code steady inside the frame.';
                timer = setInterval(
                    () => this.read(video, video.videoWidth, video.videoHeight),
                    360,
                );
            } catch {
                stop();
                this.status = 'Camera unavailable. Choose an image instead.';
            }
        },
        async file(event) {
            const file = event.target.files[0];
            if (!file) return;
            stop();
            this.status = 'Reading the image…';
            try {
                const img = await createImageBitmap(file);
                if (!(await this.read(img, img.width, img.height)))
                    this.status = 'No QR found. Try a clearer photo.';
                img.close();
            } catch {
                this.status = 'Try a PNG or JPEG file.';
            }
        },
    };
});
Alpine.start();
$('[data-period]')?.addEventListener('change', (e) => e.target.form.requestSubmit());
$('[data-share]')?.addEventListener('click', async (e) => {
    const b = e.currentTarget,
        url = b.dataset.share;
    try {
        if (navigator.share) await navigator.share({ url });
        else {
            await navigator.clipboard.writeText(url);
            b.textContent = 'Link copied';
        }
    } catch (err) {
        if (err.name !== 'AbortError') prompt('Copy verification link', url);
    }
});
document.addEventListener('submit', (e) => {
    if (e.defaultPrevented) return;
    const b = e.submitter;
    if (!b) return;
    b.setAttribute('aria-busy', 'true');
});
window.addEventListener('pageshow', () =>
    document.querySelectorAll('[aria-busy]').forEach((b) => b.removeAttribute('aria-busy')),
);
if ($('#wizard')) import('./wizard.js');
if ($('#designer')) import('./designer.js');
// All unsaved brand previews stay in this browser.
const studio = document.querySelector('[data-studio]');
if (studio) {
    const form = studio.closest('form');
    const input = (key) => form.elements.namedItem(key);
    const tones = [...form.querySelectorAll('[data-tone]')];
    const refresh = () => {
        const color = input('accent').value;
        studio.style.setProperty('--swatch', color);
        studio.style.textAlign = input('portal_layout').value === 'centered' ? 'center' : 'left';
        studio.querySelector('p').style.marginInline =
            studio.style.textAlign === 'center' ? 'auto' : '0';
        for (const field of studio.querySelectorAll('[data-copy]')) {
            const key = field.dataset.copy;
            field.textContent =
                input(key).value.trim() ||
                (key === 'portal_intro'
                    ? 'Check a certificate issued by ' +
                      input('organization').value +
                      ' using its unique ID or the QR code printed on the document.'
                    : '');
        }
        for (const tone of tones)
            tone.setAttribute('aria-pressed', String(color === tone.dataset.tone));
    };
    for (const tone of tones)
        tone.addEventListener('click', () => {
            input('accent').value = tone.dataset.tone;
            refresh();
        });
    for (const img of form.querySelectorAll('[data-sample]')) {
        const field = input(img.dataset.sample);
        const original = img.getAttribute('src');
        const label = form.querySelector('[data-filename="' + img.dataset.sample + '"]');
        const caption = label?.textContent;
        const reset = input('remove_' + img.dataset.sample);
        reset?.addEventListener('change', () => {
            if (reset.checked) field.value = '';
            img.hidden = reset.checked;
            if (!reset.checked) img.src = original;
        });
        let url;
        field.addEventListener('change', () => {
            if (url) URL.revokeObjectURL(url);
            const file = field.files[0];
            if (
                file &&
                ['image/png', 'image/jpeg'].includes(file.type) &&
                file.size <= 3906 * 1024
            ) {
                url = URL.createObjectURL(file);
                img.hidden = false;
                if (img.previousElementSibling) img.previousElementSibling.style.display = 'none';
                if (label) label.textContent = caption.split(' · ')[0] + ' · selected';
                img.src = url;
                const remove = input('remove_' + img.dataset.sample);
                if (remove) remove.checked = false;
            } else {
                if (label) label.textContent = caption;
                if (original) img.src = original;
                else {
                    img.hidden = true;
                    if (img.previousElementSibling) img.previousElementSibling.style.display = '';
                }
            }
        });
    }
    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);
    refresh();
}
