using System;
using System.Collections.Generic;
using System.Globalization;
using System.IO;
using System.Runtime.InteropServices;
using System.Text;
using System.Text.RegularExpressions;
using System.Threading;
using System.Web.Script.Serialization;

internal static class Program
{
    private static readonly object OutputLock = new object();
    private static readonly JavaScriptSerializer Json = new JavaScriptSerializer();
    private static readonly Pkcs11 CardApi = new Pkcs11();
    private static readonly Timer PollTimer = new Timer(PollCard, null, Timeout.Infinite, Timeout.Infinite);
    private static volatile bool Watching;
    private static bool CardPresent;
    private static bool ReadErrorSent;
    private static bool Initialized;
    private static int PollBusy;

    private static void Main()
    {
        try
        {
            while (true)
            {
                Dictionary<string, object> request = ReadMessage();
                if (request == null) break;
                string type = Convert.ToString(request.ContainsKey("type") ? request["type"] : "");
                if (type == "PROBE")
                {
                    uint initResult = EnsureInitialized();
                    if (initResult != Pkcs11.Ok) SendError("middleware_initialize_failed");
                    else Send(new Dictionary<string, object> { { "type", "STATUS" }, { "cardPresent", CardApi.GetTokenSlots().Length > 0 } });
                }
                else if (type == "WATCH")
                {
                    bool active = request.ContainsKey("active") && Convert.ToBoolean(request["active"]);
                    if (active && !Watching) { CardPresent = false; ReadErrorSent = false; }
                    Watching = active;
                    if (Watching)
                    {
                        uint result = EnsureInitialized();
                        if (result != Pkcs11.Ok) { SendError("middleware_initialize_failed"); continue; }
                        PollTimer.Change(0, 900);
                    }
                    else PollTimer.Change(Timeout.Infinite, Timeout.Infinite);
                }
            }
        }
        catch (DllNotFoundException) { SendError("middleware_module_missing"); }
        catch (EntryPointNotFoundException) { SendError("middleware_api_unavailable"); }
        catch (BadImageFormatException) { SendError("middleware_architecture_mismatch"); }
        catch (InvalidDataException error) { SendError(error.Message); }
        catch { SendError("bridge_runtime_error"); }
        finally
        {
            PollTimer.Dispose();
            if (Initialized) CardApi.FinalizeModule();
        }
    }

    private static uint EnsureInitialized()
    {
        if (Initialized) return Pkcs11.Ok;
        uint result = CardApi.Initialize();
        if (result == Pkcs11.Ok) Initialized = true;
        return result;
    }

    private static void PollCard(object ignored)
    {
        if (!Watching || Interlocked.Exchange(ref PollBusy, 1) != 0) return;
        try
        {
            uint[] slots = CardApi.GetTokenSlots();
            if (slots.Length == 0)
            {
                CardPresent = false;
                ReadErrorSent = false;
                return;
            }
            if (CardPresent) return;
            CardPresent = true;
            Dictionary<string, string> values = CardApi.ReadCardData(slots[0]);
            Dictionary<string, object> result = Normalize(values);
            if (String.IsNullOrWhiteSpace(Convert.ToString(result["nationalNumber"])))
                throw new InvalidDataException("missing_national_number");
            Send(new Dictionary<string, object> { { "type", "CARD_DATA" }, { "data", result } });
        }
        catch
        {
            if (!ReadErrorSent) SendError("card_read_failed");
            ReadErrorSent = true;
        }
        finally { Interlocked.Exchange(ref PollBusy, 0); }
    }

    private static Dictionary<string, object> Normalize(Dictionary<string, string> values)
    {
        string streetAndNumber = Get(values, "address_street_and_number", "streetandnumber", "address_streetandnumber");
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
            { "firstNames", Get(values, "firstnames", "first_names") },
            { "lastName", Get(values, "surname", "name", "last_name") },
            { "nationalNumber", Regex.Replace(Get(values, "national_number", "nationalnumber"), @"\D", "") },
            { "dateOfBirth", ParseDate(Get(values, "date_of_birth", "dateofbirth")) },
            { "eidValidUntil", ParseDate(Get(values, "validity_end_date", "validitydateend", "card_validity_end_date")) },
            { "street", street }, { "houseNumber", house }, { "boxNumber", box },
            { "postalCode", Get(values, "address_zip", "zip", "postal_code") },
            { "city", Get(values, "address_municipality", "municipality", "city") }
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

    private sealed class Pkcs11
    {
        private const string Module = @"C:\Program Files (x86)\Belgium Identity Card\FireFox Plugin Manifests\beid_ff_pkcs11_64.dll";
        internal const uint Ok = 0;
        private const uint CkaClass = 0;
        private const uint CkaLabel = 3;
        private const uint CkaValue = 0x11;
        private const uint CkrDeviceError = 0x30;

        [StructLayout(LayoutKind.Sequential)]
        private struct Attribute
        {
            public uint Type;
            public IntPtr Value;
            public uint Length;
        }

        [StructLayout(LayoutKind.Sequential)]
        private struct SlotInfo
        {
            [MarshalAs(UnmanagedType.ByValArray, SizeConst = 64)] public byte[] SlotDescription;
            [MarshalAs(UnmanagedType.ByValArray, SizeConst = 32)] public byte[] ManufacturerId;
            public uint Flags;
            [MarshalAs(UnmanagedType.ByValArray, SizeConst = 2)] public byte[] HardwareVersion;
            [MarshalAs(UnmanagedType.ByValArray, SizeConst = 2)] public byte[] FirmwareVersion;
        }

        [DllImport(Module, CallingConvention = CallingConvention.Cdecl, EntryPoint = "C_Initialize")]
        private static extern uint CInitialize(IntPtr args);
        [DllImport(Module, CallingConvention = CallingConvention.Cdecl, EntryPoint = "C_Finalize")]
        private static extern uint CFinalize(IntPtr reserved);
        [DllImport(Module, CallingConvention = CallingConvention.Cdecl, EntryPoint = "C_GetSlotList")]
        private static extern uint CGetSlotList(byte tokenPresent, [Out] uint[] slots, ref uint count);
        [DllImport(Module, CallingConvention = CallingConvention.Cdecl, EntryPoint = "C_GetSlotInfo")]
        private static extern uint CGetSlotInfo(uint slot, out SlotInfo info);
        [DllImport(Module, CallingConvention = CallingConvention.Cdecl, EntryPoint = "C_OpenSession")]
        private static extern uint COpenSession(uint slot, uint flags, IntPtr application, IntPtr notify, out uint session);
        [DllImport(Module, CallingConvention = CallingConvention.Cdecl, EntryPoint = "C_CloseSession")]
        private static extern uint CCloseSession(uint session);
        [DllImport(Module, CallingConvention = CallingConvention.Cdecl, EntryPoint = "C_FindObjectsInit")]
        private static extern uint CFindObjectsInit(uint session, [In] Attribute[] template, uint count);
        [DllImport(Module, CallingConvention = CallingConvention.Cdecl, EntryPoint = "C_FindObjects")]
        private static extern uint CFindObjects(uint session, [Out] uint[] objects, uint maxObjects, out uint count);
        [DllImport(Module, CallingConvention = CallingConvention.Cdecl, EntryPoint = "C_FindObjectsFinal")]
        private static extern uint CFindObjectsFinal(uint session);
        [DllImport(Module, CallingConvention = CallingConvention.Cdecl, EntryPoint = "C_GetAttributeValue")]
        private static extern uint CGetAttributeValue(uint session, uint obj, [In, Out] Attribute[] attrs, uint count);

        internal uint Initialize() { return CInitialize(IntPtr.Zero); }
        internal void FinalizeModule() { CFinalize(IntPtr.Zero); }

        internal uint[] GetTokenSlots()
        {
            uint count = 0;
            // Ask for all reader slots. Asking the middleware for token-present slots
            // can return CKR_DEVICE_ERROR on an empty reader instead of an empty list.
            uint rv = CGetSlotList(0, null, ref count);
            if (rv == CkrDeviceError) return new uint[0];
            if (rv != Ok) throw new InvalidDataException("reader_query_failed_0x" + rv.ToString("X"));
            if (count == 0) return new uint[0];
            if (count > 64) throw new InvalidDataException("reader_count_invalid");
            uint[] slots = new uint[count];
            rv = CGetSlotList(0, slots, ref count);
            if (rv == CkrDeviceError) return new uint[0];
            if (rv != Ok) throw new InvalidDataException("reader_query_failed_0x" + rv.ToString("X"));
            List<uint> present = new List<uint>();
            for (int i = 0; i < count; i++)
            {
                SlotInfo info;
                rv = CGetSlotInfo(slots[i], out info);
                if (rv == Ok && (info.Flags & 1U) != 0) present.Add(slots[i]);
            }
            return present.ToArray();
        }

        internal Dictionary<string, string> ReadCardData(uint slot)
        {
            uint session;
            uint rv = COpenSession(slot, 4, IntPtr.Zero, IntPtr.Zero, out session);
            if (rv != Ok) throw new InvalidDataException("card_session_failed");
            try
            {
                IntPtr classValue = Marshal.AllocHGlobal(sizeof(uint));
                try
                {
                    Marshal.WriteInt32(classValue, 0);
                    Attribute[] query = { new Attribute { Type = CkaClass, Value = classValue, Length = sizeof(uint) } };
                    rv = CFindObjectsInit(session, query, 1);
                    if (rv != Ok) throw new InvalidDataException("card_search_failed");
                    try
                    {
                        uint[] handles = new uint[64];
                        uint found;
                        rv = CFindObjects(session, handles, 64, out found);
                        if (rv != Ok) throw new InvalidDataException("card_search_failed");
                        Dictionary<string, string> result = new Dictionary<string, string>(StringComparer.OrdinalIgnoreCase);
                        for (int i = 0; i < found; i++)
                        {
                            string label = ReadAttribute(session, handles[i], CkaLabel);
                            if (String.IsNullOrWhiteSpace(label)) continue;
                            string value = ReadAttribute(session, handles[i], CkaValue);
                            if (!String.IsNullOrWhiteSpace(value)) result[label.Trim().ToLowerInvariant()] = value.Trim();
                        }
                        return result;
                    }
                    finally { CFindObjectsFinal(session); }
                }
                finally { Marshal.FreeHGlobal(classValue); }
            }
            finally { CCloseSession(session); }
        }

        private static string ReadAttribute(uint session, uint handle, uint type)
        {
            Attribute[] query = { new Attribute { Type = type, Value = IntPtr.Zero, Length = 0 } };
            uint rv = CGetAttributeValue(session, handle, query, 1);
            if (rv != Ok || query[0].Length == 0 || query[0].Length > 16384) return "";
            IntPtr buffer = Marshal.AllocHGlobal((int)query[0].Length + 1);
            try
            {
                query[0].Value = buffer;
                rv = CGetAttributeValue(session, handle, query, 1);
                if (rv != Ok || query[0].Length > 16384) return "";
                byte[] bytes = new byte[query[0].Length];
                Marshal.Copy(buffer, bytes, 0, bytes.Length);
                return Encoding.UTF8.GetString(bytes).TrimEnd('\0');
            }
            finally { Marshal.FreeHGlobal(buffer); }
        }
    }
}
