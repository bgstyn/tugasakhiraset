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
