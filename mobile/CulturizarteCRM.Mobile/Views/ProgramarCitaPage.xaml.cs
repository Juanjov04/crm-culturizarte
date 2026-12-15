using CulturizarteCRM.Mobile.Models;
using CulturizarteCRM.Mobile.Services;

namespace CulturizarteCRM.Mobile.Views;

/// <summary>
/// Agendar una cita con un docente (observación del jurado, TITA2). La fecha y
/// la hora no pueden ser anteriores al momento actual. Funciona sin conexión.
/// </summary>
public partial class ProgramarCitaPage : ContentPage
{
    private const int MaxDiasFuturo = 365;

    private readonly SincronizacionService _sync;

    public ProgramarCitaPage(SincronizacionService sync)
    {
        InitializeComponent();
        _sync = sync;

        var ahora = DateTime.Now.AddHours(1);
        FechaPicker.MinimumDate = DateTime.Today;
        FechaPicker.MaximumDate = DateTime.Today.AddDays(MaxDiasFuturo);
        FechaPicker.Date = ahora.Date;
        HoraPicker.Time = new TimeSpan(ahora.Hour, 0, 0);
    }

    protected override async void OnAppearing()
    {
        base.OnAppearing();
        if (InstitucionPicker.ItemsSource is null)
        {
            var instituciones = await _sync.GetInstitucionesAsync();
            InstitucionPicker.ItemsSource = instituciones;
            if (instituciones.Count == 0)
            {
                MostrarError("Aún no hay colegios guardados en el teléfono. Conéctate a internet una vez para descargar el catálogo.");
            }
        }
    }

    private void OnInstitucionCambiada(object? sender, EventArgs e)
    {
        var docentes = (InstitucionPicker.SelectedItem as Institucion)?.Docentes ?? new List<Docente>();
        DocentePicker.ItemsSource = docentes;
        DocentePicker.SelectedIndex = docentes.Count == 1 ? 0 : -1;
        DocentePicker.IsEnabled = docentes.Count > 0;
    }

    private async void OnGuardarClicked(object? sender, EventArgs e)
    {
        ErrorLabel.IsVisible = false;

        if (InstitucionPicker.SelectedItem is not Institucion institucion)
        {
            MostrarError("Selecciona la institución.");
            return;
        }

        if (DocentePicker.SelectedItem is not Docente docente)
        {
            MostrarError("Selecciona el contacto.");
            return;
        }

        var fecha = FechaPicker.Date.Date.Add(HoraPicker.Time);
        if (fecha < DateTime.Now.AddMinutes(-1))
        {
            MostrarError("La fecha y hora de la cita no pueden ser anteriores a este momento.");
            return;
        }

        GuardarButton.IsEnabled = false;
        try
        {
            await _sync.GuardarVisitaAsync(new NuevaVisita
            {
                Estado = "programada",
                InstitucionId = institucion.Id,
                DocenteId = docente.Id,
                FechaVisita = new DateTimeOffset(fecha),
            }, institucion, docente);

            await DisplayAlert("Cita agendada", $"Cita con {docente.NombreCompleto} el {fecha:dd/MM/yyyy} a las {fecha:HH:mm}.", "Aceptar");
            await Shell.Current.GoToAsync("..");
        }
        catch (Exception ex)
        {
            MostrarError($"No se pudo guardar la cita en el teléfono: {ex.Message}");
        }
        finally
        {
            GuardarButton.IsEnabled = true;
        }
    }

    private void MostrarError(string mensaje)
    {
        ErrorLabel.Text = mensaje;
        ErrorLabel.IsVisible = true;
    }
}
