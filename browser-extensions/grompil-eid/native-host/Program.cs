using System;
using System.Collections.Generic;
using System.Globalization;
using System.IO;
using System.Runtime.InteropServices;
using System.Text;
using System.Text.RegularExpressions;
using System.Web.Script.Serialization;

internal static class Program
{
    private static readonly object OutputLock = new object();
    private static readonly JavaScriptSerializer Json = new JavaScriptSerializer();
    private static readonly ViewerBackend CardApi = new ViewerBackend();

    private static void Main()
    {
        try
        {
            while (true)
            {
                Dictionary<string, object> request = ReadMessage();
                if (request == null) break;
                string type = Convert.ToString(request.ContainsKey("type") ? request["type"] : "");
                if (type == "WATCH")
                {
                    bool active = request.ContainsKey("active") && Convert.ToBoolean(request["active"]);
                    if (active)
                    {
                        CardApi.Initialize();
                    }
                }
            }
        }
        catch (DllNotFoundException) { SendError("eid_backend_missing"); }
        catch (EntryPointNotFoundException) { SendError("eid_backend_api_unavailable"); }
        catch (BadImageFormatException) { SendError("eid_backend_architecture_mismatch"); }
        catch { SendError("bridge_runtime_error"); }
    }

    private static Dictionary<string, object> Normalize(Dictionary<string, string> values)
    {
        string streetAndNumber = Get(values, "address_street_and_number", "record_address_street_and_number", "streetandnumber", "address_streetandnumber");
        string street = streetAndNumber;
        string house = "";
        string box = "";
        Match address = Regex.Match(streetAndNumber, @"^(.*?)\s+(\d+[A-Za-z]?(?:-\d+[A-Za-z]?)?)(?:\s*(?:/|bus|bo[iî]te)\s*([A-Za-z0-9-]+))?\s*$", RegexOptions.IgnoreCase | RegexOptions.CultureInvariant);
        if (address.Success)
        {
            street = address.Groups[1].Value.Trim();
            house = address.Groups[2].Value.Trim();
            box = address.Groups[3].Value.Trim();
        }
        return new Dictionary<string, object>
        {
            { "firstNames", Get(values, "firstnames", "record_firstnames", "first_names") },
            { "lastName", Get(values, "surname", "record_surname", "name", "last_name") },
            { "nationalNumber", Regex.Replace(Get(values, "national_number", "record_national_number", "nationalnumber"), @"\D", "") },
            { "dateOfBirth", ParseDate(Get(values, "date_of_birth", "record_date_of_birth", "dateofbirth")) },
            { "eidValidUntil", ParseDate(Get(values, "validity_end_date", "record_validity_end_date", "validitydateend", "card_validity_end_date")) },
            { "street", street }, { "houseNumber", house }, { "boxNumber", box },
            { "postalCode", Get(values, "address_zip", "record_address_zip", "zip", "postal_code") },
            { "city", Get(values, "address_municipality", "record_address_municipality", "municipality", "city") }
        };
    }

    private static string Get(Dictionary<string, string> values, params string[] labels)
    {
        foreach (string label in labels)
            if (values.ContainsKey(label) && !String.IsNullOrWhiteSpace(values[label])) return values[label].Trim();
        return "";
    }

    private static string ParseDate(string value)
    {
        DateTime date;
        string[] formats = { "yyyyMMdd", "yyyy-MM-dd", "dd MMM yyyy", "d MMM yyyy", "dd MMMM yyyy", "d MMMM yyyy" };
        if (DateTime.TryParseExact(value.Trim(), formats, CultureInfo.InvariantCulture, DateTimeStyles.AllowWhiteSpaces, out date))
            return date.ToString("yyyy-MM-dd", CultureInfo.InvariantCulture);
        if (DateTime.TryParse(value, CultureInfo.GetCultureInfo("nl-BE"), DateTimeStyles.AllowWhiteSpaces, out date))
            return date.ToString("yyyy-MM-dd", CultureInfo.InvariantCulture);
        if (DateTime.TryParse(value, CultureInfo.GetCultureInfo("fr-BE"), DateTimeStyles.AllowWhiteSpaces, out date))
            return date.ToString("yyyy-MM-dd", CultureInfo.InvariantCulture);
        return "";
    }

    private static void SendError(string code)
    {
        Send(new Dictionary<string, object> { { "type", "ERROR" }, { "code", code } });
    }

    private static void Send(Dictionary<string, object> message)
    {
        try
        {
            byte[] body = Encoding.UTF8.GetBytes(Json.Serialize(message));
            lock (OutputLock)
            {
                Stream output = Console.OpenStandardOutput();
                byte[] size = BitConverter.GetBytes(body.Length);
                output.Write(size, 0, size.Length);
                output.Write(body, 0, body.Length);
                output.Flush();
            }
        }
        catch { }
    }

    private static byte[] ReadExact(Stream stream, int length)
    {
        byte[] bytes = new byte[length];
        int offset = 0;
        while (offset < length)
        {
            int read = stream.Read(bytes, offset, length - offset);
            if (read == 0) return null;
            offset += read;
        }
        return bytes;
    }

    private static Dictionary<string, object> ReadMessage()
    {
        Stream input = Console.OpenStandardInput();
        byte[] header = ReadExact(input, 4);
        if (header == null) return null;
        int length = BitConverter.ToInt32(header, 0);
        if (length <= 0 || length > 1024 * 1024) return null;
        byte[] body = ReadExact(input, length);
        if (body == null) return null;
        return Json.Deserialize<Dictionary<string, object>>(Encoding.UTF8.GetString(body));
    }

    private sealed class ViewerBackend
    {
        private const string Backend = @"C:\Program Files (x86)\Belgium Identity Card\EidViewer\eIDViewerBackend.dll";
        private const int StateTokenWait = 4;
        private const int StateTokenError = 9;
        private const int StateNoToken = 14;
        private const int StateNoReader = 15;
        private static readonly NewStateCallback StateCallback = OnState;
        private static readonly NewSourceCallback SourceCallback = OnSource;
        private static readonly NewStringDataCallback StringDataCallback = OnStringData;
        private static readonly NewBinaryDataCallback BinaryDataCallback = OnBinaryData;
        private static readonly LogCallback LogCallbackInstance = OnLog;
        private static readonly PinOperationResultCallback PinResultCallback = OnPinResult;
        private static readonly ReadersChangedCallback ReaderCallback = OnReadersChanged;
        private static bool Initialized;
        private static bool CardSent;
        private static int LastState = -1;

        [UnmanagedFunctionPointer(CallingConvention.Cdecl)]
        private delegate void NewStateCallback(int state);
        [UnmanagedFunctionPointer(CallingConvention.Cdecl)]
        private delegate void NewSourceCallback(int source);
        [UnmanagedFunctionPointer(CallingConvention.Cdecl)]
        private delegate void NewStringDataCallback(IntPtr label, IntPtr data);
        [UnmanagedFunctionPointer(CallingConvention.Cdecl)]
        private delegate void NewBinaryDataCallback(IntPtr label, IntPtr data, int length);
        [UnmanagedFunctionPointer(CallingConvention.Cdecl)]
        private delegate void LogCallback(int level, IntPtr message);
        [UnmanagedFunctionPointer(CallingConvention.Cdecl)]
        private delegate void PinOperationResultCallback(int operation, int result);
        [UnmanagedFunctionPointer(CallingConvention.Cdecl)]
        private delegate void ReadersChangedCallback(uint count, IntPtr slots);

        [DllImport("kernel32.dll", CharSet = CharSet.Unicode, SetLastError = true)]
        private static extern bool SetDllDirectory(string path);

        [DllImport(Backend, CallingConvention = CallingConvention.Cdecl, EntryPoint = "eid_vwr_set_cbfuncs")]
        private static extern int SetCallbacks(
            IntPtr newSource,
            IntPtr newStringData,
            IntPtr newBinaryData,
            IntPtr log,
            IntPtr newState,
            IntPtr pinOperationResult,
            IntPtr readersChanged);
        [DllImport(Backend, CallingConvention = CallingConvention.Cdecl, EntryPoint = "eid_vwr_be_select_slot")]
        private static extern void SelectSlot(int automatic, uint manualSlot);
        [DllImport(Backend, CallingConvention = CallingConvention.Cdecl, EntryPoint = "eid_vwr_be_get_xmlform")]
        private static extern IntPtr GetXmlForm();

        internal void Initialize()
        {
            if (Initialized) return;
            string directory = Path.GetDirectoryName(Backend);
            if (!SetDllDirectory(directory)) throw new InvalidOperationException("eid_backend_path_unavailable");
            int result = SetCallbacks(
                Marshal.GetFunctionPointerForDelegate(SourceCallback),
                Marshal.GetFunctionPointerForDelegate(StringDataCallback),
                Marshal.GetFunctionPointerForDelegate(BinaryDataCallback),
                Marshal.GetFunctionPointerForDelegate(LogCallbackInstance),
                Marshal.GetFunctionPointerForDelegate(StateCallback),
                Marshal.GetFunctionPointerForDelegate(PinResultCallback),
                Marshal.GetFunctionPointerForDelegate(ReaderCallback));
            if (result != 0) throw new InvalidOperationException("eid_backend_callback_setup_failed");
            Initialized = true;
        }

        private static void OnSource(int source) { }
        private static void OnStringData(IntPtr label, IntPtr data) { }
        private static void OnBinaryData(IntPtr label, IntPtr data, int length) { }
        private static void OnLog(int level, IntPtr message) { }
        private static void OnPinResult(int operation, int result) { }
        private static void OnReadersChanged(uint count, IntPtr slots) { }

        private static void OnState(int state)
        {
            try
            {
                int previousState = LastState;
                LastState = state;
                if (state == StateNoToken || state == StateNoReader)
                {
                    CardSent = false;
                    return;
                }
                if (state == StateTokenError)
                {
                    SendError("card_read_failed_after_state_" + previousState.ToString(CultureInfo.InvariantCulture));
                    return;
                }
                if (state != StateTokenWait || CardSent) return;
                IntPtr xmlPointer = GetXmlForm();
                if (xmlPointer == IntPtr.Zero) { SendError("card_data_unavailable"); return; }
                string xml = ReadUtf8(xmlPointer, 2 * 1024 * 1024);
                if (String.IsNullOrWhiteSpace(xml)) { SendError("card_data_unavailable"); return; }
                CardSent = true;
                Send(new Dictionary<string, object> { { "type", "CARD_XML" }, { "xml", xml } });
            }
            catch (Exception error) { SendError("card_callback_" + error.GetType().Name); }
        }

        private static string ReadUtf8(IntPtr pointer, int maxLength)
        {
            int length = 0;
            while (length < maxLength && Marshal.ReadByte(pointer, length) != 0) length++;
            if (length == maxLength) throw new InvalidDataException("card_data_too_large");
            byte[] bytes = new byte[length];
            Marshal.Copy(pointer, bytes, 0, length);
            return Encoding.UTF8.GetString(bytes);
        }
    }
}
