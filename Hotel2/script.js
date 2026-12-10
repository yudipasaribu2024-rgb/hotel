
document.addEventListener("DOMContentLoaded", function () {

    const checkin = document.getElementById("checkin");
    const checkout = document.getElementById("checkout");

    if (checkin && checkout) {

        const hariIni = new Date();
        const tahun = hariIni.getFullYear();
        const bulan = String(hariIni.getMonth() + 1).padStart(2, "0");
        const tanggal = String(hariIni.getDate()).padStart(2, "0");

        const tanggalSekarang =
            `${tahun}-${bulan}-${tanggal}`;

        checkin.min = tanggalSekarang;

        checkin.addEventListener("change", function () {

            checkout.min = checkin.value;

            if (checkout.value && checkout.value <= checkin.value) {
                checkout.value = "";
            }
        });

        checkout.addEventListener("change", function () {

            if (checkout.value <= checkin.value) {
                alert("Tanggal check-out harus setelah check-in!");
                checkout.value = "";
            }

        });
    }

});
