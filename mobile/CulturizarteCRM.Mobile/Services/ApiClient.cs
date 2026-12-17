using System.Net;
using System.Net.Http.Headers;
using System.Net.Http.Json;
using System.Text.Json;
using CulturizarteCRM.Mobile.Models;

namespace CulturizarteCRM.Mobile.Services;

/// <summary>Error de la API con un mensaje listo para mostrar al asesor.</summary>
public class ApiException(string message, HttpStatusCode? status = null) : Exception(message)
{
    public HttpStatusCode? Status { get; } = status;
}

/// <summary>
/// Cliente de la API RESTful de Laravel (/api/v1). Guarda el token de Sanctum
/// en el almacenamiento seguro del dispositivo.
/// </summary>
public class ApiClient
{
    private const string ClaveToken = "api_token";
    private const string ClaveUsuario = "api_usuario";

    private static readonly JsonSerializerOptions Json = new(JsonSerializerDefaults.Web);
    private readonly HttpClient _http = new() { Timeout = TimeSpan.FromSeconds(20) };

    public Usuario? UsuarioActual { get; private set; }

    /// <summary>
    /// URL del servidor. La versión final (Release) usa el portal publicado por HTTPS (RNF-04);
    /// en desarrollo (Debug) usa el servidor local: en el emulador de Android, 10.0.2.2 es el localhost de la PC.
    /// </summary>
#if DEBUG
    public string UrlBase { get; } = DeviceInfo.Platform == DevicePlatform.Android
        ? "http://10.0.2.2:8000/api/v1/"
        : "http://127.0.0.1:8000/api/v1/";
#else
    public string UrlBase { get; } = "https://crm.culturizarte.ec/api/v1/";
#endif

    public async Task<bool> RestaurarSesionAsync()
    {
        var token = await SecureStorage.GetAsync(ClaveToken);
        var usuario = Preferences.Get(ClaveUsuario, "");
        if (string.IsNullOrEmpty(token) || string.IsNullOrEmpty(usuario))
        {
            return false;
        }

        UsuarioActual = JsonSerializer.Deserialize<Usuario>(usuario, Json);
        return UsuarioActual is not null;
    }

    public async Task<Usuario> LoginAsync(string email, string password)
    {
        var datos = await EnviarAsync<LoginData>(HttpMethod.Post, "auth/login", new
        {
            email,
            password,
            device_name = $"{DeviceInfo.Manufacturer} {DeviceInfo.Model}".Trim(),
        }, conToken: false);

        await SecureStorage.SetAsync(ClaveToken, datos.Token);
        Preferences.Set(ClaveUsuario, JsonSerializer.Serialize(datos.Usuario, Json));
        UsuarioActual = datos.Usuario;
        return datos.Usuario;
    }

    public async Task LogoutAsync()
    {
        try
        {
            await EnviarAsync<object>(HttpMethod.Post, "auth/logout", null);
        }
        catch (ApiException)
        {
            // Si no hay red o el token ya expiró, igual se cierra la sesión local.
        }

        SecureStorage.Remove(ClaveToken);
        Preferences.Remove(ClaveUsuario);
        UsuarioActual = null;
    }

    public Task<List<Institucion>> GetInstitucionesAsync()
        => EnviarAsync<List<Institucion>>(HttpMethod.Get, "instituciones?con_docentes=1", null);

    public async Task<List<Visita>> GetMisVisitasAsync()
        => (await EnviarAsync<Paginado<Visita>>(HttpMethod.Get, "visitas?por_pagina=50", null)).Data;

    /// <summary>Agenda del asesor: sus citas programadas (observación del jurado).</summary>
    public async Task<List<Visita>> GetCitasAsync()
        => (await EnviarAsync<Paginado<Visita>>(HttpMethod.Get, "visitas?estado=programada&por_pagina=100", null)).Data;

    /// <summary>Sprint 5 (CU-M03): catálogo con el stock personal del asesor.</summary>
    public Task<List<Producto>> GetInventarioAsync()
        => EnviarAsync<List<Producto>>(HttpMethod.Get, "inventario", null);

    /// <summary>
    /// Sprint 6 (RF-02): envía en un solo paquete las visitas guardadas en el teléfono.
    /// Cada elemento es el JSON de una visita tal como se guardó en SQLite.
    /// </summary>
    public Task<RespuestaSincronizacion> SincronizarAsync(List<string> visitasJson)
        => EnviarAsync<RespuestaSincronizacion>(HttpMethod.Post, "sincronizacion", new
        {
            visitas = visitasJson.Select(j => JsonSerializer.Deserialize<JsonElement>(j)).ToList(),
        });

    private const int Intentos = 3;

    /// <summary>
    /// Envía la petición y lee la respuesta. Si la conexión se corta o la respuesta
    /// llega incompleta, reintenta (las visitas llevan uuid_offline, así que reenviar
    /// no las duplica). Nunca deja que un error de red o de formato cierre la app.
    /// </summary>
    private async Task<T> EnviarAsync<T>(HttpMethod metodo, string ruta, object? cuerpo, bool conToken = true)
    {
        var token = conToken ? await SecureStorage.GetAsync(ClaveToken) : null;

        for (var intento = 1; ; intento++)
        {
            using var request = new HttpRequestMessage(metodo, new Uri(new Uri(UrlBase), ruta));
            request.Headers.Accept.Add(new MediaTypeWithQualityHeaderValue("application/json"));
            if (conToken)
            {
                request.Headers.Authorization = new AuthenticationHeaderValue("Bearer", token);
            }
            if (cuerpo is not null)
            {
                request.Content = JsonContent.Create(cuerpo, options: Json);
            }

            string texto;
            HttpResponseMessage response;
            try
            {
                response = await _http.SendAsync(request);
                texto = await response.Content.ReadAsStringAsync();
            }
            catch (Exception ex) when (EsErrorDeRed(ex))
            {
                if (intento < Intentos)
                {
                    await Task.Delay(400 * intento);
                    continue;
                }
                throw new ApiException("No se pudo conectar con el servidor. Revisa tu conexión a internet.");
            }

            using (response)
            {
                if (!response.IsSuccessStatusCode)
                {
                    throw new ApiException(LeerMensajeDeError(response.StatusCode, texto), response.StatusCode);
                }

                try
                {
                    var resultado = JsonSerializer.Deserialize<ApiResponse<T>>(texto, Json);
                    return resultado is not null && resultado.Data is not null
                        ? resultado.Data
                        : default!;
                }
                catch (JsonException)
                {
                    // Respuesta cortada a mitad de camino: se vuelve a pedir.
                    if (intento < Intentos)
                    {
                        await Task.Delay(400 * intento);
                        continue;
                    }
                    throw new ApiException("La respuesta del servidor llegó incompleta. Inténtalo de nuevo.");
                }
            }
        }
    }

    /// <summary>
    /// En Android, una conexión que se corta a mitad de la petición no siempre llega como
    /// HttpRequestException: también puede ser WebException ("Software caused connection abort"),
    /// SocketException o una excepción de Java. Todas se tratan como "sin conexión".
    /// </summary>
    internal static bool EsErrorDeRed(Exception ex) => ex is HttpRequestException
        or TaskCanceledException
        or IOException
        or System.Net.WebException
        or System.Net.Sockets.SocketException
#if ANDROID
        or Java.Lang.Throwable
#endif
        || (ex.InnerException is not null && EsErrorDeRed(ex.InnerException));

    private static string LeerMensajeDeError(HttpStatusCode status, string texto)
    {
        if (status == HttpStatusCode.Unauthorized && !texto.Contains("Credenciales"))
        {
            return "Tu sesión expiró. Vuelve a iniciar sesión.";
        }

        try
        {
            using var doc = JsonDocument.Parse(texto);
            var raiz = doc.RootElement;

            // Errores de validación de Laravel (422): se muestran todos.
            if (raiz.TryGetProperty("errors", out var errores))
            {
                var mensajes = errores.EnumerateObject()
                    .SelectMany(campo => campo.Value.EnumerateArray().Select(m => m.GetString()))
                    .Where(m => !string.IsNullOrWhiteSpace(m));
                return string.Join("\n", mensajes);
            }

            if (raiz.TryGetProperty("message", out var mensaje) && !string.IsNullOrWhiteSpace(mensaje.GetString()))
            {
                return mensaje.GetString()!;
            }
        }
        catch (JsonException)
        {
        }

        return $"Error del servidor ({(int)status}).";
    }
}
