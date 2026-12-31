const specification = document.querySelector('textarea[name="specification"]');
const counter = document.querySelector('[data-specification-count]');
if (specification && counter) {
    const update = () => { counter.textContent = specification.value.length; };
    specification.addEventListener('input', update);
    window.addEventListener('pageshow', update);
    update();
}

export function syncLocationFloor(room, floor) {
    floor.value = room.selectedOptions[0]?.dataset.floor || '';
}

document.querySelectorAll('[data-asset-room]').forEach((room) => {
    const floor = room.form?.querySelector('[name="floor"]');
    if (!floor) return;
    const update = () => syncLocationFloor(room, floor);
    room.addEventListener('change', update);
    window.addEventListener('pageshow', update);
    update();
});
