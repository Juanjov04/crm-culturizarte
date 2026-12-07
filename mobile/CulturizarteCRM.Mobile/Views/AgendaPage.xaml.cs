using CulturizarteCRM.Mobile.Models;
using CulturizarteCRM.Mobile.Services;

namespace CulturizarteCRM.Mobile.Views;

/// <summary>
/// Agenda del asesor (observación del jurado, TITA2): sus citas programadas,
/// incluidas las que agendó el administrador al registrar al docente. Desde aquí
/// se registra lo ocurrido en la visita o se cancela la cita. Funciona sin conexión.
/// </summary>
public partial class AgendaPage : ContentPage
{
    private readonly SincronizacionService _sync;

    public AgendaPage(SincronizacionService sync)
    {
        InitializeComponent();
        _sync = sync;
    }

    protected override async void OnAppearing()
    {
        base.OnAppearing();
        _sync.Cambio += OnCambio;
        await CargarAsync();
    }

    protected override void OnDisappearing()
    {
        base.OnDisappearing();
        _sync.Cambio -= OnCambio;
    }

    private void OnCambio(object? sender, EventArgs e) => MainThread.BeginInvokeOnMainThread(async () => await CargarAsync());

    private async void OnRefrescar(object? sender, EventArgs e)
    {
        await _sync.SincronizarAsync();
        await CargarAsync();
    }

    private async Task CargarAsync()
    {
        ListaCitas.ItemsSource = await _sync.GetCitasAsync();
        Refresco.IsRefreshing = false;
    }

    private async void OnProgramarClicked(object? sender, EventArgs e)
        => await Shell.Current.GoToAsync(nameof(ProgramarCitaPage));

    private async void OnCitaSeleccionada(object? sender, SelectionChangedEventArgs e)
    {
        ListaCitas.SelectedItem = null;
        if (e.CurrentSelection.FirstOrDefault() is not Visita cita)
        {
            return;
        }

        var opcion = await DisplayActionSheet(
            $"{cita.Titulo}\n{cita.Docente?.NombreCompleto} · {cita.FechaTexto}",
            "Volver", null, "Registrar la visita", "Cancelar la cita");

        if (opcion == "Registrar la visita")
        {
            _sync.CitaSeleccionada = cita;
            await Shell.Current.GoToAsync(nameof(VisitaFormPage));
        }
        else if (opcion == "Cancelar la cita")
        {
            var motivo = await DisplayPromptAsync("Cancelar cita", "¿Por qué se cancela la cita?", "Cancelar cita", "Volver", maxLength: 500);
            if (string.IsNullOrWhiteSpace(motivo))
            {
                return;
            }

            await _sync.GuardarVisitaAsync(new NuevaVisita
            {
                UuidOffline = cita.UuidOffline,
                Estado = "cancelada",
                MotivoCancelacion = motivo.Trim(),
                InstitucionId = cita.InstitucionId,
                DocenteId = cita.DocenteId,
                FechaVisita = DateTimeOffset.Now,
            }, cita.Institucion ?? new Institucion { Nombre = cita.Titulo }, cita.Docente ?? new Docente());

            await CargarAsync();
        }
    }
}
