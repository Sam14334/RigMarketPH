export function initProfile() {
    const photoInput = document.getElementById('profile-photo');
    const filename = document.getElementById('profile-photo-filename');
    const showFilename = () => {
        filename.textContent = photoInput.files[0]?.name ?? '';
    };

    photoInput.addEventListener('change', showFilename);
    showFilename();
}
