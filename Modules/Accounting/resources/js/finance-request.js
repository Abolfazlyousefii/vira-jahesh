export function financeRequest(url) {
    return async function request(data, href = url) {
        let res;
        try {
            res = await fetch(href, {
                method: data ? 'POST' : 'GET',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN':
                        document.querySelector('[name=csrf-token]').content,
                },
                body: data ? JSON.stringify(data) : undefined,
                cache: 'no-store',
            });
        } catch {
            throw Error(
                'ارتباط قطع شد. پیش از تلاش دوباره وضعیت ثبت را بررسی کنید.',
            );
        }
        const result = await res.json().catch(() => null);
        if (!res.ok || !result)
            throw Error(
                (res.status === 422 &&
                    Object.values(result?.errors || {}).flat()[0]) ||
                    {
                        403: 'دسترسی لازم را ندارید.',
                        404: 'فاکتور یا برگه دیگر در دسترس نیست.',
                        419: 'نشست پایان یافته است. صفحه را تازه کنید.',
                        401: 'دوباره وارد ویرا شوید.',
                    }[res.status] ||
                    'پاسخ معتبر دریافت نشد. وضعیت دفتر را بررسی کنید.',
            );
        return result;
    };
}
