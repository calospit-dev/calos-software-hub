/**
 * ======================================================================
 * Calos Software Hub — Client Interactivity & UI Utilities
 * ======================================================================
 */

document.addEventListener('DOMContentLoaded', () => {

    // 1. Toast Notification Helper
    function showToast(message, icon = '✓') {
        let toast = document.querySelector('.csh-toast');
        if (!toast) {
            toast = document.createElement('div');
            toast.className = 'csh-toast';
            document.body.appendChild(toast);
        }

        toast.innerHTML = `<span>${icon}</span> <span>${message}</span>`;
        toast.classList.add('show');

        setTimeout(() => {
            toast.classList.remove('show');
        }, 3000);
    }

    // 2. One-Click Clipboard Copy
    document.querySelectorAll('[data-clipboard]').forEach(button => {
        button.addEventListener('click', async (e) => {
            e.preventDefault();
            const textToCopy = button.getAttribute('data-clipboard');
            if (!textToCopy) return;

            try {
                await navigator.clipboard.writeText(textToCopy);
                showToast('Copiato negli appunti!');
                
                // Effetto visivo rapido sul pulsante
                const originalText = button.innerHTML;
                button.innerHTML = '✓ Copiato!';
                setTimeout(() => {
                    button.innerHTML = originalText;
                }, 1800);
            } catch (err) {
                // Fallback manuale per browser datati
                const tempInput = document.createElement('input');
                tempInput.value = textToCopy;
                document.body.appendChild(tempInput);
                tempInput.select();
                document.execCommand('copy');
                document.body.removeChild(tempInput);
                showToast('Copiato negli appunti!');
            }
        });
    });

    // 3. File Drag & Drop Enhancer
    const dropArea = document.getElementById('fileDropArea');
    const fileInput = document.getElementById('package_file');
    const dropTitle = document.getElementById('dropFileName');

    if (dropArea && fileInput) {
        ['dragenter', 'dragover'].forEach(eventName => {
            dropArea.addEventListener(eventName, (e) => {
                e.preventDefault();
                e.stopPropagation();
                dropArea.classList.add('is-dragover');
            }, false);
        });

        ['dragleave', 'drop'].forEach(eventName => {
            dropArea.addEventListener(eventName, (e) => {
                e.preventDefault();
                e.stopPropagation();
                dropArea.classList.remove('is-dragover');
            }, false);
        });

        dropArea.addEventListener('drop', (e) => {
            const dt = e.dataTransfer;
            const files = dt.files;
            if (files.length > 0) {
                fileInput.files = files;
                updateDropFileInfo(files[0]);
            }
        });

        fileInput.addEventListener('change', () => {
            if (fileInput.files.length > 0) {
                updateDropFileInfo(fileInput.files[0]);
            }
        });

        function updateDropFileInfo(file) {
            if (!dropTitle) return;
            const sizeMb = (file.size / (1024 * 1024)).toFixed(2);
            dropTitle.innerHTML = `File selezionato: <strong>${file.name}</strong> (${sizeMb} MB)`;
            dropTitle.style.color = 'var(--accent-cyan)';
        }
    }
});
