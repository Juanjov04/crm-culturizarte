using System.Collections.Concurrent;
using CulturizarteCRM.Mobile.Models;

namespace CulturizarteCRM.Mobile.Services;

/// <summary>
/// Descarga las fotos de las portadas y las guarda en el teléfono, así se ven
/// también sin conexión. Se bajan de a una y con reintentos: si una descarga se
/// corta, se vuelve a pedir en lugar de quedar el recuadro vacío.
/// </summary>
public class PortadasService
{
    private const int Intentos = 3;

    private readonly HttpClient _http = new() { Timeout = TimeSpan.FromSeconds(20) };
    private readonly SemaphoreSlim _cola = new(1, 1);
    private readonly ConcurrentDictionary<string, bool> _fallidas = new();
    private readonly string _carpeta = Path.Combine(FileSystem.CacheDirectory, "portadas");

    /// <summary>Pone la foto guardada de cada producto y descarga las que falten.</summary>
    public async Task CargarAsync(IEnumerable<Producto> productos, CancellationToken cancelar = default)
    {
        Directory.CreateDirectory(_carpeta);
        var pendientes = new List<Producto>();

        foreach (var producto in productos.Where(p => p.TienePortada))
        {
            var archivo = Archivo(producto.PortadaUrl!);
            if (File.Exists(archivo))
            {
                producto.PortadaLocal = archivo;
            }
            else
            {
                pendientes.Add(producto);
            }
        }

        foreach (var producto in pendientes)
        {
            if (cancelar.IsCancellationRequested) return;
            producto.PortadaLocal = await DescargarAsync(producto.PortadaUrl!, cancelar);
        }
    }

    private async Task<string?> DescargarAsync(string url, CancellationToken cancelar)
    {
        var archivo = Archivo(url);
        await _cola.WaitAsync(cancelar);
        try
        {
            if (File.Exists(archivo)) return archivo;

            for (var intento = 1; intento <= Intentos; intento++)
            {
                try
                {
                    using var respuesta = await _http.GetAsync(url, cancelar);
                    if (!respuesta.IsSuccessStatusCode) return null;

                    var bytes = await respuesta.Content.ReadAsByteArrayAsync(cancelar);
                    // Descarga cortada: el tamaño no coincide con el anunciado.
                    var esperado = respuesta.Content.Headers.ContentLength;
                    if (bytes.Length == 0 || (esperado is not null && bytes.Length != esperado)) throw new IOException("Descarga incompleta");

                    var temporal = archivo + ".tmp";
                    await File.WriteAllBytesAsync(temporal, bytes, cancelar);
                    File.Move(temporal, archivo, overwrite: true);
                    _fallidas.TryRemove(url, out _);
                    return archivo;
                }
                catch (Exception ex) when (ex is HttpRequestException or IOException or TaskCanceledException && !cancelar.IsCancellationRequested)
                {
                    await Task.Delay(500 * intento, cancelar);
                }
            }

            _fallidas[url] = true;
            return null;
        }
        catch (OperationCanceledException)
        {
            return null;
        }
        finally
        {
            _cola.Release();
        }
    }

    /// <summary>Nombre del archivo local: el nombre de la foto en el servidor (único por foto).</summary>
    private string Archivo(string url)
    {
        var nombre = Path.GetFileName(new Uri(url).AbsolutePath);
        return Path.Combine(_carpeta, string.IsNullOrWhiteSpace(nombre) ? $"{url.GetHashCode():x}.jpg" : nombre);
    }
}
