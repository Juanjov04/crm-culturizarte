using Android.App;
using Android.Runtime;

namespace CulturizarteCRM.Mobile;

#if DEBUG
[Application(UsesCleartextTraffic = true)] // servidor local http://10.0.2.2:8000 durante el desarrollo
#else
[Application]
#endif
public class MainApplication : MauiApplication
{
	public MainApplication(IntPtr handle, JniHandleOwnership ownership)
		: base(handle, ownership)
	{
		// Red de seguridad: si un corte de conexión se escapa de algún manejador,
		// se registra y la app sigue abierta en modo sin conexión en vez de cerrarse.
		AndroidEnvironment.UnhandledExceptionRaiser += (_, e) =>
		{
			if (CulturizarteCRM.Mobile.Services.ApiClient.EsErrorDeRed(e.Exception))
			{
				Android.Util.Log.Warn("CulturizarteCRM", $"Error de red ignorado: {e.Exception.Message}");
				e.Handled = true;
			}
		};
		TaskScheduler.UnobservedTaskException += (_, e) => e.SetObserved();
	}

	protected override MauiApp CreateMauiApp() => MauiProgram.CreateMauiApp();
}
