(() => {
    'use strict';

    const $ = (id) => document.getElementById(id);
    const MAX_PAGE = 15000;
    const state = {
        page: pageFromLocation(),
        signature: '',
        byId: new Map(),
        reply: null,
        sending: false,
        timer: null,
        failures: 0,
    };

    let statusTimer = null;

    function pageFromLocation() {
        const value = parseInt(new URLSearchParams(location.search).get('page'), 10);
        return Number.isFinite(value) && value > 0 ? Math.min(value, MAX_PAGE) : 1;
    }

    function cookieGet(name) {
        const prefix = name + '=';
        for (const part of document.cookie.split(';')) {
            const item = part.trim();
            if (item.startsWith(prefix)) {
                try {
                    return decodeURIComponent(item.slice(prefix.length));
                } catch (err) {
                    return '';
                }
            }
        }
        return '';
    }

    function cookieSet(name, value) {
        let cookie = name + '=' + encodeURIComponent(value) + '; Path=/; Max-Age=31536000; SameSite=Lax';
        if (location.protocol === 'https:') {
            cookie += '; Secure';
        }
        document.cookie = cookie;
    }

    function cookieDel(name) {
        let cookie = name + '=; Path=/; Max-Age=0; SameSite=Lax';
        if (location.protocol === 'https:') {
            cookie += '; Secure';
        }
        document.cookie = cookie;
    }

    function setStatus(text) {
        const node = $('status');
        node.textContent = text;
        clearTimeout(statusTimer);
        if (text) {
            statusTimer = setTimeout(() => {
                node.textContent = '';
            }, 5000);
        }
    }

    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text !== undefined) {
            node.textContent = text;
        }
        return node;
    }

    function safeUrl(url) {
        return typeof url === 'string' && /^https?:\/\//i.test(url) ? url : '';
    }

    async function fetchJSON(url, options = {}) {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 30000);
        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                cache: 'no-store',
                signal: controller.signal,
                ...options,
            });
            const data = await response.json().catch(() => null);
            if (!data || typeof data !== 'object') {
                throw new Error('bad response');
            }
            return data;
        } finally {
            clearTimeout(timer);
        }
    }

    function updatePager(hasMore) {
        const prev = $('prev');
        const next = $('next');
        prev.href = '?page=' + Math.max(1, state.page - 1);
        next.href = '?page=' + Math.min(MAX_PAGE, state.page + 1);
        prev.hidden = state.page <= 1;
        next.hidden = !hasMore;
        $('page-label').textContent = 'Trang ' + state.page;
    }

    function signatureOf(groups) {
        let first = '';
        let last = '';
        let total = 0;
        groups.forEach((group) => {
            (group.messages || []).forEach((message) => {
                const id = String(message.id || '');
                if (!first) {
                    first = id;
                }
                last = id;
                total += 1;
            });
        });
        return total ? first + ':' + last + ':' + total : 'empty';
    }

    function renderQuote(quote) {
        const box = el('blockquote', 'chat-quote');
        box.appendChild(el('b', '', quote.name || ''));

        if (quote.type === 1) {
            const url = safeUrl(quote.url);
            if (url) {
                const img = el('img');
                img.src = url;
                img.alt = '';
                img.loading = 'lazy';
                img.referrerPolicy = 'no-referrer';
                box.appendChild(img);
            }
        } else {
            const body = el('div');
            body.innerHTML = typeof quote.html === 'string' ? quote.html : '';
            box.appendChild(body);
        }

        return box;
    }

    function renderMessage(message, user) {
        const box = el('div', 'chat-msg');

        if (message.type === 1) {
            const url = safeUrl(message.url);
            if (url) {
                const link = el('a', 'chat-image');
                link.href = url;
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
                const img = el('img');
                img.src = url;
                img.alt = '';
                img.loading = 'lazy';
                img.referrerPolicy = 'no-referrer';
                link.appendChild(img);
                box.appendChild(link);
            }
        } else {
            const body = el('div', 'chat-body');
            if (message.quote) {
                body.appendChild(renderQuote(message.quote));
            }
            const html = el('div', 'chat-text');
            html.innerHTML = typeof message.html === 'string' ? message.html : '';
            body.appendChild(html);
            box.appendChild(body);
        }

        const meta = el('div', 'chat-meta');
        meta.appendChild(el('small', 'chat-time', message.time || ''));
        const reply = el('button', 'reply-btn', 'trả lời');
        reply.type = 'button';
        reply.dataset.id = String(message.id || '');
        meta.appendChild(reply);
        box.appendChild(meta);

        state.byId.set(String(message.id || ''), {
            message,
            userName: user.name || '',
        });

        return box;
    }

    function renderGroup(group) {
        const user = group.user || {};
        const box = el('div', 'chat');
        const header = el('div', 'chat-header');
        const avatar = safeUrl(user.avatar);

        if (avatar) {
            const img = el('img', 'chat-avatar');
            img.src = avatar;
            img.alt = '';
            img.loading = 'lazy';
            img.referrerPolicy = 'no-referrer';
            header.appendChild(img);
        }

        const name = el('b', 'chat-name', user.name || '');
        const color = typeof user.color === 'string' && /^(#[0-9a-f]{3,8}|[a-z]{3,20})$/i.test(user.color)
            ? user.color
            : '#555';
        name.style.color = color;
        header.appendChild(name);
        box.appendChild(header);

        (group.messages || []).forEach((message) => {
            box.appendChild(renderMessage(message, user));
        });

        return box;
    }

    function renderFeed(groups) {
        const feed = $('feed');
        feed.textContent = '';
        state.byId.clear();

        if (!groups.length) {
            feed.appendChild(el('p', 'empty', 'Chưa có tin nhắn'));
            return;
        }

        groups.forEach((group) => {
            feed.appendChild(renderGroup(group));
        });
    }

    function schedule(ms) {
        clearTimeout(state.timer);
        state.timer = setTimeout(() => loadFeed(false), ms);
    }

    async function loadFeed(initial = false) {
        if (document.hidden && !initial) {
            return;
        }

        if (state.sending) {
            schedule(1000);
            return;
        }

        try {
            const data = await fetchJSON('api.php?action=feed&page=' + state.page);

            if (!data.ok) {
                throw new Error(data.msg || 'feed error');
            }

            state.failures = 0;

            if (data.stale) {
                setStatus('Đang dùng dữ liệu cũ do lỗi mạng');
            }

            const signature = signatureOf(data.groups || []);
            if (signature !== state.signature) {
                state.signature = signature;
                renderFeed(data.groups || []);
            }

            updatePager(!!data.has_more);
            schedule(1000);
        } catch (err) {
            state.failures += 1;
            setStatus('Không tải được tin nhắn, thử lại...');
            schedule(state.failures > 2 ? 5000 : 2000);
        }
    }

    function renderReply() {
        const box = $('reply-preview');
        box.hidden = !state.reply;

        if (!state.reply) {
            return;
        }

        const { message, userName } = state.reply;
        $('reply-name').textContent = userName;
        const body = $('reply-body');
        body.textContent = '';

        if (message.type === 1) {
            const url = safeUrl(message.url);
            if (url) {
                const img = el('img');
                img.src = url;
                img.alt = '';
                img.loading = 'lazy';
                body.appendChild(img);
            } else {
                body.textContent = '(Ảnh không hợp lệ)';
            }
            return;
        }

        const temp = el('div');
        temp.innerHTML = typeof message.html === 'string' ? message.html : '';
        const text = (temp.textContent || '').trim();
        body.textContent = text.length > 128 ? text.slice(0, 128) + '...' : text;
    }

    async function send(payload) {
        if (state.sending) {
            return null;
        }

        state.sending = true;
        setStatus('Đang gửi...');

        try {
            const data = await fetchJSON('api.php?action=send', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams(payload),
            });

            if (!data.ok) {
                setStatus(data.msg || 'Gửi thất bại');
                return null;
            }

            setStatus('');
            return data;
        } catch (err) {
            setStatus('Gửi thất bại');
            return null;
        } finally {
            state.sending = false;
            clearTimeout(state.timer);
            loadFeed(false);
        }
    }

    function initAuth() {
        const email = cookieGet('vbook.user');
        const loggedIn = email !== '';
        $('compose').hidden = !loggedIn;
        $('logout').hidden = !loggedIn;
        $('login').hidden = loggedIn;
        $('status').textContent = loggedIn ? email : 'Bạn chưa đăng nhập!';
    }

    $('text').addEventListener('input', () => {
        const lines = $('text').value ? $('text').value.split('\n').length : 1;
        $('text').rows = Math.max(4, Math.min(lines, 15));
    });

    $('compose').addEventListener('submit', async (event) => {
        event.preventDefault();
        const text = $('text').value.trim();

        if (text === '') {
            return;
        }

        const payload = { text };
        if (state.reply) {
            payload.quote_id = state.reply.id;
        }

        const result = await send(payload);
        if (result) {
            $('text').value = '';
            $('text').rows = 4;
            state.reply = null;
            renderReply();
        }
    });

    $('upload').addEventListener('click', () => {
        const input = document.createElement('input');
        input.type = 'file';
        input.accept = 'image/*';

        input.addEventListener('change', async () => {
            const file = input.files && input.files[0];
            if (!file) {
                return;
            }

            if (file.size > 10 * 1024 * 1024) {
                setStatus('Ảnh tối đa 10MB');
                return;
            }

            if (!confirm('xác nhận up ảnh này?')) {
                return;
            }

            setStatus('Đang up ảnh...');
            const form = new FormData();
            form.append('image', file);

            try {
                const uploaded = await fetchJSON('upload.php', {
                    method: 'POST',
                    body: form,
                });

                if (!uploaded.ok) {
                    setStatus(uploaded.msg || 'Upload thất bại');
                    return;
                }

                const result = await send({
                    image: JSON.stringify({
                        url: uploaded.url,
                        width: uploaded.width,
                        height: uploaded.height,
                    }),
                });

                if (result) {
                    setStatus('Đã gửi ảnh');
                }
            } catch (err) {
                setStatus('Upload thất bại');
            }
        });

        input.click();
    });

    $('feed').addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : event.target.parentElement;
        const button = target && target.closest('.reply-btn');
        if (!button) {
            return;
        }

        const entry = state.byId.get(button.dataset.id);
        if (!entry) {
            return;
        }

        state.reply = {
            id: button.dataset.id,
            message: entry.message,
            userName: entry.userName,
        };
        renderReply();
        $('text').focus();
        $('compose').scrollIntoView({ behavior: 'smooth', block: 'center' });
    });

    $('reply-cancel').addEventListener('click', () => {
        state.reply = null;
        renderReply();
    });

    $('login').addEventListener('submit', (event) => {
        event.preventDefault();
        const email = $('email').value.trim();
        const password = $('password').value;

        if (email === '' || password === '') {
            setStatus('Nhập email và mật khẩu');
            return;
        }

        cookieSet('vbook.user', email);
        cookieSet('vbook.pass', password);
        location.reload();
    });

    $('logout').addEventListener('click', () => {
        if (!confirm('Bạn có chắc muốn đăng xuất không?')) {
            return;
        }

        cookieDel('vbook.user');
        cookieDel('vbook.pass');
        location.reload();
    });

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            clearTimeout(state.timer);
            state.timer = null;
            return;
        }
        loadFeed(false);
    });

    initAuth();
    updatePager(true);
    loadFeed(true);
})();
