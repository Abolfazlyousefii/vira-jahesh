import '../css/vira-warehouse-workspace.css';
import '../css/vira-warehouse-reservations.css';
import '../css/vira-parties.css';
import { partyDirectory } from './party-directory.js';
import { salesDashboardCharts, salesReportUi } from './sales-dashboard.js';
import { commerceDialog, preserveCommerceDialogFocus, trapCommerceDialogTab } from './commerce-dialogs.js';
import { ledgerBrowser } from './ledger-browser.js';
import '../../Modules/Accounting/resources/assets/register.css';
import '../../Modules/Accounting/resources/assets/trial-balance.css';
import '../../Modules/Accounting/resources/assets/fiscal-year.css';
import '../../Modules/Accounting/resources/assets/treasury.css';
import '../../Modules/Accounting/resources/assets/cheques.css';
import '../../Modules/Accounting/resources/assets/expenses.css';
import { expenseSummary } from '../../Modules/Accounting/resources/assets/expense-summary.js';
import { journalEditorUi } from './journal-editor.js';
import '../../Modules/Accounting/resources/assets/journal-desk.css';
import { viraChart } from '../../Modules/Accounting/resources/assets/chart.js';
import '../../Modules/Accounting/resources/assets/chart.css';
import { panelNavigation } from './panel-navigation.js';
import { catalogMatrix } from './catalog-matrix.js';
import { productWorkspace } from './product-workspace.js';
import { productRowMenu } from './product-row-menu.js';
import '../css/vira-invoice-composer-v3.css';
import '../css/vira-proforma-composer.css';
import { createVariantDraft, invoiceComposer } from './invoice-composer-v3.js';
import '../css/vira-invoice-workspace.css';
import '../css/vira-invoice-archive.css';
import '../css/vira-invoice-detail.css';
import { createInvoiceVisitMap } from './invoice-visit-map.js';
import { createArchiveScroll, createInvoiceArchive, createInvoiceActions } from './invoice-archive.js';
import './bootstrap';
import { localizePersianDigits, observePersianDigits } from './persian-digits.js';
import '../css/vira-phase1.css';
import '../css/vira-workspace.css';
import '../css/vira-catalog-upgrade.css';
import '../css/vira-reports.css';
import '../css/vira-customer-profile.css';
import '../css/vira-minimal.css';
import '../css/vira-v4.css';
import '../css/vira-management.css';
import '../css/vira-customers-360.css';
import '../css/vira-catalog-v2.css';
import '../css/vira-feedback.css';
import '../css/vira-login.css';
import '../css/vira-customer-workspace.css';
import '../css/vira-transfers.css';
import '../css/vira-sales-dashboard.css';
import '../css/vira-crm-followups.css';
import { chartShape, chartIsEmpty } from './vira-sales-chart.js';
import { createCustomerInfiniteScroll } from './customer-infinite-scroll.js';
import {
    Livewire,
    Alpine,
} from '../../vendor/livewire/livewire/dist/livewire.esm';
import {
    createIcons,
    Eye,
    Paperclip,
    Keyboard,
    LayoutDashboard,
    LayoutTemplate,
    MonitorSmartphone,
    Globe,
    ArrowLeftRight,
    ContactRound,
    Boxes,
    ReceiptText,
    Undo2,
    ScanLine,
    Store,
    Blocks,
    PanelRightClose,
    Menu,
    Moon,
    Sun,
    ShieldCheck,
    Package,
    LogIn,
    LogOut,
    ClipboardList,
    ClipboardPaste,
    Warehouse,
    Check,
    ChevronLeft,
    ArrowLeft,
    CheckCheck,
    ArrowRight,
    Users,
    Activity,
    CircleHelp,
    ImagePlus,
    Image,
    Columns3,
    PackageSearch,
    Shapes,
    UserRoundCog,
    UserRound,
    UserPlus,
    Search,
    List,
    Download,
    Plus,
    Trash2,
    LayoutGrid,
    ChevronDown,
    X,
    ExternalLink,
    PackagePlus,
    CalendarPlus,
    ChartNoAxesCombined,
    Wallet,
    CreditCard,
    NotebookPen,
    MessageSquare,
    Clock,
    ClockAlert,
    CalendarDays,
    ArrowUp,
    ArrowDown,
    ArrowUpDown,
    UsersRound,
    SearchX,
    Pencil,
    Smartphone,
    Phone,
    MapPin,
    MessageCircle,
    Settings,
    SlidersHorizontal,
    Printer,
    CalendarRange,
    LoaderCircle,
    ChevronRight,
    RotateCcw,
    CheckCircle2,
    History,
    Upload,
    PackageOpen,
    Layers2,
    Expand,
    Copy,
    CopyPlus,
    SquarePen,
    ScanBarcode,
    ClipboardCheck,
    ShieldBan,
    CirclePause,
    Archive,
    Building2,
    BriefcaseBusiness,
    Ellipsis,
    FileText,
    Files,
    BookOpen,
    BookOpenText,
    BookOpenCheck,
    Sheet,
    ArrowDownLeft,
    ArrowUpRight,
    ChevronUp,
    ChevronsUpDown,
    ListChecks,
    Calculator,
    ListTree,
    Save,
    Scale,
    Layers,
    ShoppingBag,
    Truck,
    WalletCards,
    Zap,
} from 'lucide';

const iconSet = {
    Eye,
    Paperclip,
    Keyboard,
    Building2,
    BriefcaseBusiness,
    Ellipsis,
    FileText,
    Files,
    BookOpen,
    BookOpenText,
    BookOpenCheck,
    Sheet,
    ArrowDownLeft,
    ArrowUpRight,
    ChevronUp,
    ChevronsUpDown,
    ListChecks,
    Calculator,
    ListTree,
    Save,
    Scale,
    Layers,
    ShoppingBag,
    Truck,
    WalletCards,
    Zap,
    Upload,
    PackageOpen,
    Layers2,
    Expand,
    Copy,
    CopyPlus,
    SquarePen,
    ScanBarcode,
    ClipboardCheck,
    ShieldBan,
    CirclePause,
    Archive,
    History,
    Printer,
    ArrowLeftRight,
    LayoutDashboard,
    LayoutTemplate,
    MonitorSmartphone,
    Globe,
    ContactRound,
    Boxes,
    ReceiptText,
    Undo2,
    ScanLine,
    Store,
    Blocks,
    PanelRightClose,
    Menu,
    Moon,
    Sun,
    ShieldCheck,
    Package,
    LogIn,
    LogOut,
    ClipboardList,
    ClipboardPaste,
    Warehouse,
    Check,
    ChevronLeft,
    ArrowLeft,
    CheckCheck,
    ArrowRight,
    Users,
    Activity,
    CircleHelp,
    ImagePlus,
    Image,
    Columns3,
    PackageSearch,
    Shapes,
    UserRoundCog,
    UserRound,
    UserPlus,
    Search,
    List,
    Download,
    Plus,
    Trash2,
    LayoutGrid,
    ChevronDown,
    X,
    ExternalLink,
    PackagePlus,
    CalendarPlus,
    ChartNoAxesCombined,
    Wallet,
    CreditCard,
    NotebookPen,
    MessageSquare,
    Clock,
    ClockAlert,
    CalendarDays,
    ArrowUp,
    ArrowDown,
    ArrowUpDown,
    UsersRound,
    SearchX,
    Pencil,
    Smartphone,
    Phone,
    MapPin,
    MessageCircle,
    Settings,
    SlidersHorizontal,
    CalendarRange,
    LoaderCircle,
    ChevronRight,
    RotateCcw,
    CheckCircle2,
};
const refreshIcons = () =>
    createIcons({
        icons: iconSet,
        attrs: { width: 18, height: 18, 'aria-hidden': true },
    });

Alpine.data('viraChart', viraChart);
Alpine.data('salesDashboardCharts', salesDashboardCharts);
Alpine.data('salesReportUi', salesReportUi);
Alpine.data('invoiceVariantDraft', createVariantDraft);
Alpine.data('invoiceComposerV3', invoiceComposer);
Alpine.data('viraSalesChart', (series) => ({
    period: 'week',
    get points() { return series[this.period] || []; },
    get shape() { return chartShape(this.points); },
    get empty() { return chartIsEmpty(this.points); },
    get total() { return series.formatted?.[this.period] ?? '۰'; },
}));

Alpine.data('workspace', () => ({
    menu: false,
    more: false,
    quickOpen: false,
    searchOpen: false,
    searchTerm: '',
}));

Alpine.data('customerInfiniteScroll', (wire) => {
    const scroll = createCustomerInfiniteScroll(wire);

    return {
        init() {
            this.$nextTick(() => scroll.observe(this.$refs.sentinel));
        },
        destroy() {
            scroll.destroy();
        },
    };
});

const localizeAppNumbers = () => {
    const root = document.getElementById('jstudio');

    if (!root) {
        return;
    }

    observePersianDigits(root);
    localizePersianDigits(root);
};

const refreshAppUi = () => {
    refreshIcons();
    localizeAppNumbers();
};

document.addEventListener('livewire:navigated', refreshAppUi);
document.addEventListener('DOMContentLoaded', refreshAppUi);
Livewire.hook('morphed', refreshAppUi);
Livewire.hook('morphed', () => queueMicrotask(() => preserveCommerceDialogFocus(document)));
document.addEventListener('keydown', (event) => trapCommerceDialogTab(event, document));
Alpine.data('commerceDialog', commerceDialog);
Alpine.data('ledgerBrowser', ledgerBrowser);
Alpine.data('expenseSummary', expenseSummary);
Alpine.data('journalEditorUi', journalEditorUi);
Alpine.data('panelNavigation', panelNavigation);
Alpine.data('productWorkspace', productWorkspace);
Alpine.data('catalogMatrix', catalogMatrix);
Alpine.data('productRowMenu', productRowMenu);
Alpine.data('partyDirectory', partyDirectory);
Alpine.data('invoiceVisitMap', createInvoiceVisitMap);
Alpine.data('invoiceArchive', createInvoiceArchive);
Alpine.data('warehouseInfiniteScroll', createArchiveScroll);
Alpine.data('invoiceActions', createInvoiceActions);
Livewire.start();
refreshAppUi();

import '../css/vira-shell.css';

import '../css/vira-workdesk.css';

import '../css/vira-internal-pages.css';

import '../css/vira-section-accents.css';

import '../css/vira-customer-grid.css';
import '../css/vira-organization-chart.css';
import '../css/commerce-presentation.css';
import '../css/vira-mobile.css';
import '../css/vira-products-workspace.css';
import '../css/vira-catalog-definitions.css';
import '../css/vira-catalog-surface.css';
import '../css/vira-catalog-live.css';
