// Source file for the certificate issuer signature (draw or upload).
// Build with: npm run build:signature  (output: js/signature/signature.js)
import SignaturePad from 'signature_pad';

document.addEventListener('DOMContentLoaded', () => {
    const canvas = document.getElementById('signatureCanva');
    if (!canvas) {
        return;
    }

    const hiddenInput = document.getElementById('signatureData');
    const clearBtn = document.getElementById('clearSignature');
    const fileInput = document.getElementById('signatureFile');
    const filePreview = document.getElementById('signatureFilePreview');
    const drawTab = document.getElementById('sigDrawTab');
    const uploadTab = document.getElementById('sigUploadTab');

    // Transparent background, so the signature looks good on any template.
    const signaturePad = new SignaturePad(canvas, {
        backgroundColor: 'rgba(255, 255, 255, 0)',
        penColor: 'rgb(0, 0, 0)',
    });

    // Match the canvas drawing buffer to its CSS size (and HiDPI screens),
    // otherwise the strokes appear offset / blurry.
    function resizeCanvas() {
        if (!canvas.offsetWidth) {
            return; // canvas is hidden (other tab active)
        }
        const data = signaturePad.toData();
        const ratio = Math.max(window.devicePixelRatio || 1, 1);
        canvas.width = canvas.offsetWidth * ratio;
        canvas.height = canvas.offsetHeight * ratio;
        canvas.getContext('2d').scale(ratio, ratio);
        signaturePad.clear();
        signaturePad.fromData(data);
    }

    window.addEventListener('resize', resizeCanvas);
    resizeCanvas();

    function clearDrawing() {
        signaturePad.clear();
        if (hiddenInput) {
            hiddenInput.value = '';
        }
    }

    function clearFile() {
        if (fileInput) {
            fileInput.value = '';
        }
        if (filePreview) {
            filePreview.removeAttribute('src');
            filePreview.classList.add('d-none');
        }
    }

    if (clearBtn) {
        clearBtn.addEventListener('click', clearDrawing);
    }

    // Only one source is sent: switching tab discards the other one.
    if (drawTab) {
        drawTab.addEventListener('shown.bs.tab', () => {
            clearFile();
            resizeCanvas();
        });
    }
    if (uploadTab) {
        uploadTab.addEventListener('shown.bs.tab', clearDrawing);
    }

    // Preview of the uploaded image.
    if (fileInput && filePreview) {
        fileInput.addEventListener('change', () => {
            const file = fileInput.files && fileInput.files[0];
            if (file && /^image\/(png|jpeg)$/.test(file.type)) {
                filePreview.src = URL.createObjectURL(file);
                filePreview.classList.remove('d-none');
            } else {
                clearFile();
            }
        });
    }

    // Put the drawn signature (PNG data URL) into the hidden field on submit.
    function storeSignature() {
        if (hiddenInput) {
            hiddenInput.value = signaturePad.isEmpty() ? '' : signaturePad.toDataURL('image/png');
        }
    }

    const form = canvas.closest('form');
    if (form) {
        form.addEventListener('submit', storeSignature);
    }
});
