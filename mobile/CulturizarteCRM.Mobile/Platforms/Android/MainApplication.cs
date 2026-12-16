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
	}

	protected override MauiApp CreateMauiApp() => MauiProgram.CreateMauiApp();
}
