# Makes Velocity's windows Velocity's own on the Windows taskbar: their own icon and name, and a pin
# that starts Velocity (through velocity.ps1) instead of a bare Chrome. Used by velocity.ps1.

Add-Type -Namespace Velocity -Name Taskbar -UsingNamespace System.Text, System.Collections.Generic -MemberDefinition @'
[StructLayout(LayoutKind.Sequential, Pack = 4)] public struct Key { public Guid Set; public uint Id; }
[StructLayout(LayoutKind.Sequential)] public struct Value { public ushort Type, R1, R2, R3; public IntPtr P, P2; }
[ComImport, Guid("886D8EEB-8CF2-4446-8D02-CDBA1DBDCF99"), InterfaceType(ComInterfaceType.InterfaceIsIUnknown)]
public interface IPropertyStore {
    void GetCount(out uint n);
    void GetAt(uint i, out Key key);
    void GetValue(ref Key key, out Value value);
    void SetValue(ref Key key, ref Value value);
    void Commit();
}
[DllImport("shell32.dll", PreserveSig = false)] static extern void SHGetPropertyStoreForWindow(IntPtr h, ref Guid iid, [MarshalAs(UnmanagedType.Interface)] out IPropertyStore store);
[DllImport("ole32.dll")] static extern int PropVariantClear(ref Value value);
delegate bool Each(IntPtr h, IntPtr l);
[DllImport("user32.dll")] static extern bool EnumWindows(Each each, IntPtr l);
[DllImport("user32.dll")] static extern bool IsWindowVisible(IntPtr h);
[DllImport("user32.dll")] static extern IntPtr GetWindow(IntPtr h, uint cmd);
[DllImport("user32.dll")] static extern uint GetWindowThreadProcessId(IntPtr h, out uint pid);
[DllImport("user32.dll", CharSet = CharSet.Unicode)] static extern int GetClassName(IntPtr h, StringBuilder s, int n);

// System.AppUserModel.*: 2 = RelaunchCommand, 3 = RelaunchIconResource, 4 = RelaunchDisplayNameResource, 5 = ID
static Key K(uint id) { Key k; k.Set = new Guid("9F4C2855-9F79-4B39-A8D0-E1D42DE1D5F3"); k.Id = id; return k; }
static IPropertyStore Store(IntPtr h) {
    Guid iid = new Guid("886D8EEB-8CF2-4446-8D02-CDBA1DBDCF99"); IPropertyStore s;
    SHGetPropertyStoreForWindow(h, ref iid, out s); return s;
}
static void Put(IPropertyStore s, uint id, string text) {
    Key k = K(id); Value v = new Value(); v.Type = 31; v.P = Marshal.StringToCoTaskMemUni(text);
    try { s.SetValue(ref k, ref v); } finally { PropVariantClear(ref v); }
}
public static string Read(IntPtr h, uint id) {
    IPropertyStore s = Store(h); Key k = K(id); Value v = new Value();
    try { s.GetValue(ref k, out v); return v.Type == 31 ? Marshal.PtrToStringUni(v.P) : null; }
    finally { PropVariantClear(ref v); Marshal.ReleaseComObject(s); }
}
// The browser windows of one process that have a taskbar button.
public static IntPtr[] Windows(uint pid) {
    List<IntPtr> found = new List<IntPtr>();
    EnumWindows(delegate(IntPtr h, IntPtr l) {
        uint p; GetWindowThreadProcessId(h, out p);
        if (p == pid && IsWindowVisible(h) && GetWindow(h, 4) == IntPtr.Zero) {
            StringBuilder c = new StringBuilder(64); GetClassName(h, c, 64);
            if (c.ToString() == "Chrome_WidgetWin_1") found.Add(h);
        }
        return true;
    }, IntPtr.Zero);
    return found.ToArray();
}
// The ID goes last: it is what makes the taskbar look at the window again.
public static bool Brand(IntPtr h, string id, string name, string icon, string command) {
    if (Read(h, 5) == id) return false;
    IPropertyStore s = Store(h);
    try { Put(s, 2, command); Put(s, 4, name); Put(s, 3, icon); Put(s, 5, id); s.Commit(); return true; }
    finally { Marshal.ReleaseComObject(s); }
}
'@

$TaskbarIcon = Join-Path $PSScriptRoot 'velocity.ico'
$TaskbarStart = "`"$env:SystemRoot\System32\WindowsPowerShell\v1.0\powershell.exe`" -NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File `"$(Join-Path $PSScriptRoot 'velocity.ps1')`""

# Gives every window of these browser processes Velocity's icon. Windows already done are left alone.
function BrandWindows($processIds) {
    foreach ($id in $processIds) {
        foreach ($h in [Velocity.Taskbar]::Windows($id)) {
            [void][Velocity.Taskbar]::Brand($h, 'Velocity.App', 'Velocity', "$TaskbarIcon,0", $TaskbarStart)
        }
    }
}
