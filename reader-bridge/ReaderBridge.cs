// PCG RFID reader bridge.
// Reads the UID of a 13.56 MHz card on a USB PC/SC reader (ACS ACR122U) and serves it to the
// Laravel app over HTTP on 127.0.0.1 only. Uses Windows' built-in winscard.dll; nothing to install.
//
// Compiled at start-up by ReaderBridge.ps1 (Windows PowerShell 5.1 = C# 5: no $"", no ?.).
//
// Endpoints (GET):
//   /status              -> {"ok":true,"reader":"ACS ACR122 0","readers":[...]}
//   /uid?timeout=10      -> waits up to timeout seconds (1-30) for a card, then {"ok":true,"uid":"04A1B2C3D4E5F6"}
//   /uid?skip=<uid>      -> same, but ignores that card while it stays on the reader (for continuous scanning)
// Errors: {"ok":false,"error":"no_reader|timeout|still_present|read_failed|bad_request","message":"..."}
//   still_present = timed out while the skipped card was still on the reader.

using System;
using System.Collections.Generic;
using System.IO;
using System.Net;
using System.Net.Sockets;
using System.Runtime.InteropServices;
using System.Text;

namespace PcgReaderBridge
{
    public class ReaderException : Exception
    {
        public string Code;
        public ReaderException(string code, string message) : base(message) { Code = code; }
    }

    public static class Pcsc
    {
        const uint SCOPE_USER = 0, SHARE_SHARED = 2, PROTOCOL_T0_T1 = 3, LEAVE_CARD = 0;
        const uint STATE_UNAWARE = 0, STATE_CHANGED = 0x2, STATE_PRESENT = 0x20;
        const int S_OK = 0;
        static readonly int E_TIMEOUT = unchecked((int)0x8010000A);
        static readonly int E_NO_READERS = unchecked((int)0x8010002E);
        static readonly int E_NO_SERVICE = unchecked((int)0x8010001D);
        static readonly int E_SERVICE_STOPPED = unchecked((int)0x8010001E);

        [StructLayout(LayoutKind.Sequential, CharSet = CharSet.Unicode)]
        struct ReaderState
        {
            public string Reader;
            public IntPtr UserData;
            public uint CurrentState;
            public uint EventState;
            public uint AtrLength;
            [MarshalAs(UnmanagedType.ByValArray, SizeConst = 36)] public byte[] Atr;
        }

        [DllImport("winscard.dll")] static extern int SCardEstablishContext(uint scope, IntPtr r1, IntPtr r2, out IntPtr ctx);
        [DllImport("winscard.dll")] static extern int SCardReleaseContext(IntPtr ctx);
        [DllImport("winscard.dll", CharSet = CharSet.Unicode, EntryPoint = "SCardListReadersW")] static extern int SCardListReaders(IntPtr ctx, string groups, char[] readers, ref int length);
        [DllImport("winscard.dll", CharSet = CharSet.Unicode, EntryPoint = "SCardGetStatusChangeW")] static extern int SCardGetStatusChange(IntPtr ctx, uint timeoutMs, [In, Out] ReaderState[] states, int count);
        [DllImport("winscard.dll", CharSet = CharSet.Unicode, EntryPoint = "SCardConnectW")] static extern int SCardConnect(IntPtr ctx, string reader, uint share, uint protocols, out IntPtr card, out uint protocol);
        [DllImport("winscard.dll")] static extern int SCardDisconnect(IntPtr card, uint disposition);
        [DllImport("winscard.dll")] static extern int SCardTransmit(IntPtr card, IntPtr sendPci, byte[] send, int sendLength, IntPtr recvPci, byte[] recv, ref int recvLength);

        static IntPtr Context()
        {
            IntPtr ctx;
            int rc = SCardEstablishContext(SCOPE_USER, IntPtr.Zero, IntPtr.Zero, out ctx);
            if (rc == E_NO_SERVICE || rc == E_SERVICE_STOPPED)
                throw new ReaderException("no_reader", "No card reader found. Plug in the ACR122U reader.");
            if (rc != S_OK) throw new ReaderException("read_failed", "Smart card service error 0x" + rc.ToString("X8"));
            return ctx;
        }

        public static List<string> ListReaders()
        {
            IntPtr ctx = Context();
            try { return ListReaders(ctx); }
            finally { SCardReleaseContext(ctx); }
        }

        static List<string> ListReaders(IntPtr ctx)
        {
            var names = new List<string>();
            int length = 0;
            int rc = SCardListReaders(ctx, null, null, ref length);
            if (rc == E_NO_READERS || rc == E_NO_SERVICE || rc == E_SERVICE_STOPPED) return names;
            if (rc != S_OK) throw new ReaderException("read_failed", "Could not list readers: 0x" + rc.ToString("X8"));
            var buffer = new char[length];
            rc = SCardListReaders(ctx, null, buffer, ref length);
            if (rc != S_OK) return names;
            foreach (string name in new string(buffer).Split('\0'))
                if (name.Length > 0) names.Add(name);
            return names;
        }

        /// Prefer a reader whose name contains the filter (e.g. "ACR122"); else the first reader.
        public static string PickReader(List<string> readers, string filter)
        {
            if (readers.Count == 0) throw new ReaderException("no_reader", "No card reader found. Plug in the ACR122U reader.");
            foreach (string r in readers)
                if (!string.IsNullOrEmpty(filter) && r.IndexOf(filter, StringComparison.OrdinalIgnoreCase) >= 0) return r;
            return readers[0];
        }

        /// Waits for a card and returns its UID.
        /// skip: UID returned last time. If that same card is still lying on the reader, it is ignored
        /// until it is lifted off; a new tap of it (after lifting) is returned again.
        public static string WaitForUid(string filter, int timeoutMs, string skip)
        {
            IntPtr ctx = Context();
            try
            {
                string reader = PickReader(ListReaders(ctx), filter);
                var states = new ReaderState[] { new ReaderState { Reader = reader, CurrentState = STATE_UNAWARE, Atr = new byte[36] } };
                DateTime deadline = DateTime.UtcNow.AddMilliseconds(timeoutMs);

                int rc = SCardGetStatusChange(ctx, 0, states, 1); // current state, returns at once
                Check(rc, "timeout", "No card was tapped.");
                while (true)
                {
                    WaitFor(ctx, states, true, deadline, "timeout", "No card was tapped.");
                    string uid = ReadUid(ctx, reader);
                    if (string.IsNullOrEmpty(skip) || !uid.Equals(skip, StringComparison.OrdinalIgnoreCase)) return uid;
                    WaitFor(ctx, states, false, deadline, "still_present", "The same card is still on the reader.");
                }
            }
            finally { SCardReleaseContext(ctx); }
        }

        static void WaitFor(IntPtr ctx, ReaderState[] states, bool present, DateTime deadline, string timeoutCode, string timeoutMessage)
        {
            while (((states[0].EventState & STATE_PRESENT) != 0) != present)
            {
                int left = (int)(deadline - DateTime.UtcNow).TotalMilliseconds;
                if (left <= 0) throw new ReaderException(timeoutCode, timeoutMessage);
                states[0].CurrentState = states[0].EventState & ~STATE_CHANGED;
                Check(SCardGetStatusChange(ctx, (uint)left, states, 1), timeoutCode, timeoutMessage);
            }
        }

        static void Check(int rc, string timeoutCode, string timeoutMessage)
        {
            if (rc == E_TIMEOUT) throw new ReaderException(timeoutCode, timeoutMessage);
            if (rc != S_OK) throw new ReaderException("no_reader", "The reader was disconnected.");
        }

        static string ReadUid(IntPtr ctx, string reader)
        {
            IntPtr card; uint protocol;
            int rc = SCardConnect(ctx, reader, SHARE_SHARED, PROTOCOL_T0_T1, out card, out protocol);
            if (rc != S_OK) throw new ReaderException("read_failed", "Could not connect to the card. Hold it still on the reader. (0x" + rc.ToString("X8") + ")");

            IntPtr pci = Marshal.AllocHGlobal(8);
            try
            {
                Marshal.WriteInt32(pci, 0, (int)protocol);
                Marshal.WriteInt32(pci, 4, 8);
                byte[] getUid = { 0xFF, 0xCA, 0x00, 0x00, 0x00 }; // PC/SC "Get Data: UID"
                byte[] recv = new byte[64];
                int recvLength = recv.Length;
                rc = SCardTransmit(card, pci, getUid, getUid.Length, IntPtr.Zero, recv, ref recvLength);
                if (rc != S_OK || recvLength < 3 || recv[recvLength - 2] != 0x90 || recv[recvLength - 1] != 0x00)
                    throw new ReaderException("read_failed", "Could not read the card. Tap it again.");
                return BitConverter.ToString(recv, 0, recvLength - 2).Replace("-", "");
            }
            finally
            {
                Marshal.FreeHGlobal(pci);
                SCardDisconnect(card, LEAVE_CARD);
            }
        }
    }

    public static class Server
    {
        // ponytail: one request at a time. A /uid wait blocks other calls until it ends (max 30 s).
        // Fine for one officer per PC; use a thread per request if several pages share one bridge.
        public static void Run(int port, string allowedOrigins, string readerFilter)
        {
            var origins = new HashSet<string>(StringComparer.OrdinalIgnoreCase);
            foreach (string o in allowedOrigins.Split(',')) if (o.Trim().Length > 0) origins.Add(o.Trim().TrimEnd('/'));

            var listener = new TcpListener(IPAddress.Loopback, port);
            listener.Start();
            Console.WriteLine("PCG reader bridge listening on http://127.0.0.1:" + port);
            Console.WriteLine("Allowed pages: " + string.Join(", ", origins));
            Console.WriteLine("Keep this window open while using the reader. Close it to stop.");

            while (true)
            {
                using (TcpClient client = listener.AcceptTcpClient())
                {
                    try { Handle(client, origins, readerFilter); }
                    catch (Exception e) { Console.WriteLine(DateTime.Now.ToString("HH:mm:ss") + " request failed: " + e.Message); }
                }
            }
        }

        static void Handle(TcpClient client, HashSet<string> origins, string readerFilter)
        {
            client.ReceiveTimeout = 5000;
            NetworkStream stream = client.GetStream();
            var reader = new StreamReader(stream, Encoding.ASCII);
            string requestLine = reader.ReadLine();
            if (requestLine == null) return;
            string origin = null, line;
            while (!string.IsNullOrEmpty(line = reader.ReadLine()))
                if (line.StartsWith("Origin:", StringComparison.OrdinalIgnoreCase)) origin = line.Substring(7).Trim();

            string[] parts = requestLine.Split(' ');
            string method = parts[0];
            string target = parts.Length > 1 ? parts[1] : "/";
            string path = target.Split('?')[0];

            // Pages from other sites may not use the reader. Requests without Origin (e.g. curl) are local tools.
            if (origin != null && !origins.Contains(origin)) { Send(stream, 403, null, Error("forbidden", "Origin not allowed: " + origin)); return; }

            if (method == "OPTIONS") { Send(stream, 204, origin, null); return; }
            if (method != "GET") { Send(stream, 405, origin, Error("bad_request", "Use GET.")); return; }

            string body;
            try
            {
                if (path == "/status")
                {
                    List<string> readers = Pcsc.ListReaders();
                    string picked = Pcsc.PickReader(readers, readerFilter);
                    var quoted = new List<string>();
                    foreach (string r in readers) quoted.Add(Json(r));
                    body = "{\"ok\":true,\"reader\":" + Json(picked) + ",\"readers\":[" + string.Join(",", quoted) + "]}";
                }
                else if (path == "/uid")
                {
                    int seconds = 10;
                    string skip = null;
                    string q = target.Contains("?") ? target.Substring(target.IndexOf('?') + 1) : "";
                    foreach (string kv in q.Split('&'))
                    {
                        if (kv.StartsWith("timeout=")) int.TryParse(kv.Substring(8), out seconds);
                        if (kv.StartsWith("skip=")) skip = kv.Substring(5);
                    }
                    seconds = Math.Max(1, Math.Min(30, seconds));

                    string uid = Pcsc.WaitForUid(readerFilter, seconds * 1000, skip);
                    Console.WriteLine(DateTime.Now.ToString("HH:mm:ss") + " card read: " + uid);
                    body = "{\"ok\":true,\"uid\":" + Json(uid) + "}";
                }
                else { Send(stream, 404, origin, Error("bad_request", "Unknown path.")); return; }
            }
            catch (ReaderException e) { body = Error(e.Code, e.Message); }

            Send(stream, 200, origin, body);
        }

        static string Error(string code, string message)
        {
            return "{\"ok\":false,\"error\":" + Json(code) + ",\"message\":" + Json(message) + "}";
        }

        static string Json(string s)
        {
            var sb = new StringBuilder("\"");
            foreach (char c in s)
            {
                if (c == '"' || c == '\\') sb.Append('\\').Append(c);
                else if (c < 0x20) sb.Append("\\u").Append(((int)c).ToString("x4"));
                else sb.Append(c);
            }
            return sb.Append('"').ToString();
        }

        static void Send(NetworkStream stream, int status, string origin, string body)
        {
            byte[] bytes = Encoding.UTF8.GetBytes(body ?? "");
            var head = new StringBuilder();
            head.Append("HTTP/1.1 " + status + " " + (status == 200 ? "OK" : status == 204 ? "No Content" : "Error") + "\r\n");
            head.Append("Content-Type: application/json; charset=utf-8\r\n");
            head.Append("Cache-Control: no-store\r\n");
            if (origin != null)
            {
                head.Append("Access-Control-Allow-Origin: " + origin + "\r\n");
                head.Append("Access-Control-Allow-Methods: GET\r\n");
                head.Append("Access-Control-Allow-Private-Network: true\r\n");
                head.Append("Vary: Origin\r\n");
            }
            head.Append("Content-Length: " + bytes.Length + "\r\nConnection: close\r\n\r\n");
            byte[] h = Encoding.ASCII.GetBytes(head.ToString());
            stream.Write(h, 0, h.Length);
            stream.Write(bytes, 0, bytes.Length);
        }
    }
}
