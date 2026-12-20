import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const root = new URL('../', import.meta.url);
const documents = [
    '01-product-and-status.fa.md',
    '02-erp-and-pos.fa.md',
    '03-customers-and-crm.fa.md',
    '04-storefront.fa.md',
    '05-engineering-and-design.fa.md',
    '06-roadmap-and-handoff.fa.md',
    '07-phase1-widgets-and-sections.fa.md',
];

const index = readFileSync(new URL('docs/product/README.md', root), 'utf8');
const review = index.split('\n').find((line) => line.startsWith('آخرین بازبینی:'));
if (!review) throw new Error('Product documentation review metadata is missing.');

const introduction = `# مرجع کامل محصول ویرا — یکپارچه با جهش

${review}

این سند مستقل برای ارسال به یک چت یا همکار جدید است؛ برای شناخت محصول به فایل دیگری وابسته نیست. محتوای آن از هفت سند مرجع داخل docs/product ساخته شده است. برای تغییر پایدار، ابتدا همان سندهای تفکیکی را ویرایش و سپس دستور زیر را از ریشهٔ پروژه اجرا کنید:

\`node scripts/build-product-context.mjs\`

**قاعدهٔ اصلی:** «هدف محصول» با «قابلیت پیاده‌شده» تفاوت دارد. پایهٔ مشتری و پرونده با سوابق مجاز فروش/مرجوعی/پیگیری، کالا با تصویر/تنوع، کارکنان با ورود موبایل/رمز و OTP پیامکی قابل‌تنظیم، موجودی، رسید خرید و تأمین‌کننده، انتقال فوری، پیش‌فاکتور و رزرو فروش مستقیم، حوالهٔ خروجِ ارسال، فروش و مرجوعی با پرداخت دستی، گزارش فروش/بازپرداخت/خالص، هشدار موجودی، صندوق، ویجت‌ها، هستهٔ حسابداری و قواعد صدور سند برای خزانه، چک، هزینه، تنخواه و فروش تأییدشده ساخته شده‌اند. سایت و اتصال وردپرس برنامه‌ای مستقل برای آینده است. تطبیق و تسویهٔ خرید، تخصیص دریافت مشتری، ثبت بهای خروج، سود ناخالص و سندهای برگشت از خرید و فروش در دسترس‌اند. خزانه‌داری از تطبیق صورت‌حساب بانک و کارت‌خوان با دفتر و پیش‌بینی نقدینگی پشتیبانی می‌کند. سه گزارش مدیریتی سود و زیان، ترازنامه و جریان وجوه نقد به همراه کنترل دوره در دفتر حسابداری در دسترس‌اند. پذیرش حسابدار روی یک دورهٔ واقعی، صورت‌های قانونی جامع، خرید و رزرو اینترنتی و بازپرداخت بانکی خودکار در دامنهٔ این تحویل نیستند. تصمیم‌های باز و پیشنهادها را توافق قطعی یا قابلیت آماده تلقی نکنید.

رمز، توکن و دادهٔ واقعی مشتری در این سند قرار ندارد. برای شروع چت جدید، متن‌های آمادهٔ بخش آخر را به همراه همین فایل بفرستید.
`;

const sections = documents.map((name) => {
    const content = readFileSync(new URL(`docs/product/${name}`, root), 'utf8');
    return content.trim().replace(/^(#{1,5}) /gm, '$1# ');
});

const output = new URL('VIRA-PROJECT-CONTEXT.fa.md', root);
writeFileSync(output, `${introduction.trim()}\n\n---\n\n${sections.join('\n\n---\n\n')}\n`, 'utf8');
console.log(`Product context built: ${fileURLToPath(output)}`);
