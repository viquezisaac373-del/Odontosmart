/* Confirmaciones visuales compartidas por las vistas de OdontoSmart.
 * Requiere SweetAlert2, cargado por views/sidebar.php.
 */
(function () {
    "use strict";

    function opciones(mensaje) {
        return {
            title: "Confirmar acción",
            text: mensaje,
            icon: "question",
            showCancelButton: true,
            confirmButtonText: "Sí, continuar",
            cancelButtonText: "Cancelar",
            confirmButtonColor: "#264CBF",
            cancelButtonColor: "#6c757d",
            reverseButtons: true,
            allowOutsideClick: false
        };
    }

    window.OdontoDialog = {
        confirmarEnlace: function (evento, enlace, mensaje) {
            if (evento) evento.preventDefault();
            if (typeof Swal === "undefined") {
                console.error("No se pudo cargar SweetAlert2. No se ejecutó la acción.");
                return false;
            }
            Swal.fire(opciones(mensaje)).then(function (resultado) {
                if (resultado.isConfirmed) {
                    window.location.assign(enlace.href);
                }
            });
            return false;
        },
        confirmarFormulario: function (evento, formulario, mensaje) {
            if (evento) evento.preventDefault();
            if (typeof Swal === "undefined") {
                console.error("No se pudo cargar SweetAlert2. No se envió el formulario.");
                return false;
            }
            Swal.fire(opciones(mensaje)).then(function (resultado) {
                if (resultado.isConfirmed) {
                    HTMLFormElement.prototype.submit.call(formulario);
                }
            });
            return false;
        }
    };
})();
