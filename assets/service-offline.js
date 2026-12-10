(() => {
    const pending = new Map();
    window.WLServiceOffline = {
        async prepare(service, ui, langs, container) {
            let status = container.querySelector('.service-cache-status');
            if (!status) {
                status = document.createElement('p');
                status.className = 'service-cache-status';
                status.setAttribute('role', 'status');
                status.style.cssText = 'font:13px system-ui;margin:6px 12px;color:inherit';
                container.append(status);
            }
            const th = ui === 'th';
            const key = `${service}:${ui}:${langs.join(',')}`;
            const paint = (message, compact) => {
                status.textContent = container.dataset.compactPlayer === 'true' ? compact : message;
                status.title = message;
                status.setAttribute('aria-label', message);
            };
            status.setAttribute('role', 'status');
            paint(th ? 'กำลังบันทึกการนมัสการสำหรับออฟไลน์…' : 'Saving this service for offline use…',
                th ? 'กำลังบันทึกออฟไลน์…' : 'Saving offline…');
            try {
                if (!pending.has(key)) {
                    const task = (async () => {
                        if (!('serviceWorker' in navigator)) throw new Error('Offline storage is not supported by this browser.');
                        const reg = navigator.onLine
                            ? await navigator.serviceWorker.register('sw.js', { updateViaCache: 'none' })
                            : await navigator.serviceWorker.getRegistration();
                        if (!reg) throw new Error('This service has not been saved.');
                        await navigator.serviceWorker.ready;
                        const next = reg.installing || reg.waiting;
                        if (next && next.state !== 'activated') {
                            await new Promise((resolve, reject) => {
                                const timer = setTimeout(() => reject(new Error('Offline worker update timed out.')), 20000);
                                next.addEventListener('statechange', () => {
                                    if (next.state === 'activated') { clearTimeout(timer); resolve(); }
                                    else if (next.state === 'redundant') { clearTimeout(timer); reject(new Error('Offline worker update failed.')); }
                                });
                            });
                        }
                        const worker = reg.active || navigator.serviceWorker.controller;
                        if (!worker) throw new Error('Offline worker is not active.');
                        await new Promise((resolve, reject) => {
                            const channel = new MessageChannel();
                            const timer = setTimeout(() => { channel.port1.close(); reject(new Error('Service download timed out.')); }, 600000);
                            channel.port1.onmessage = ({ data }) => {
                                clearTimeout(timer);
                                channel.port1.close();
                                if (data.ok) resolve();
                                else reject(new Error('The complete service could not be saved.'));
                            };
                            worker.postMessage({ type: navigator.onLine ? 'cache-service' : 'service-status', service: Number(service), ui, langs }, [channel.port2]);
                        });
                    })();
                    pending.set(key, task);
                    task.then(() => pending.delete(key), () => pending.delete(key));
                }
                await pending.get(key);
                paint(!navigator.onLine
                    ? (th ? 'ออฟไลน์ — ใช้ข้อมูลการนมัสการที่บันทึกไว้ ดูได้อย่างเดียว' : 'Offline — using the saved service, read-only.')
                    : (th ? 'พร้อมใช้ออฟไลน์ — ข้อมูลการนมัสการและคอร์ดทั้งหมด (ไม่รวมสตรีมสื่อ)' : 'Offline ready — service details and all charts saved (media streams require internet).'),
                !navigator.onLine ? (th ? 'ออฟไลน์ · ดูได้อย่างเดียว' : 'Offline · read-only')
                    : (th ? 'พร้อมใช้ออฟไลน์ · สื่อใช้อินเทอร์เน็ต' : 'Offline ready · media needs internet'));
            } catch (error) {
                console.error('Service offline preparation failed:', error);
                if (!('serviceWorker' in navigator) && window.isSecureContext === false) {
                    paint(th ? 'ไม่สามารถบันทึกออฟไลน์ผ่าน HTTP ได้ กรุณาเปิดแอปผ่าน HTTPS หรือ localhost' : 'Offline saving requires HTTPS or localhost. Open the app using a secure address.',
                        th ? 'ออฟไลน์ต้องใช้ HTTPS หรือ localhost' : 'Offline saving requires HTTPS or localhost');
                } else if (!('serviceWorker' in navigator)) {
                    paint(th ? 'เบราว์เซอร์นี้ไม่รองรับการบันทึกออฟไลน์' : 'Offline saving is not supported by this browser.',
                        th ? 'เบราว์เซอร์ไม่รองรับออฟไลน์' : 'Offline saving is not supported');
                } else {
                    paint(th ? 'บันทึกออฟไลน์ไม่ครบ กรุณาเชื่อมต่อแล้วเปิดการนมัสการอีกครั้ง' : 'Offline save incomplete. Stay connected and reopen the service to retry.',
                        th ? 'บันทึกออฟไลน์ไม่ครบ · เปิดอีกครั้ง' : 'Offline save incomplete · reopen to retry');
                }
                status.setAttribute('role', 'alert');
            }
        },
    };
})();
