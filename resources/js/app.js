import './bootstrap';

// Clicking the dark area around a window closes it. When someone highlights text and lets go of the
// mouse outside the window, the browser reports a click there too, so ignore clicks that began elsewhere.
let pressedOn = null;

document.addEventListener('mousedown', (event) => (pressedOn = event.target), true);
document.addEventListener('click', (event) => {
    if (pressedOn && event.target !== pressedOn && event.target.matches('.fixed.inset-0')) {
        event.stopImmediatePropagation();
    }

    pressedOn = null;
}, true);
