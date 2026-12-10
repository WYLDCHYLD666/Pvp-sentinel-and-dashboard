// assets.json (Block 1): the full current asset list every tick, plus the
// assets that left since the last write. "complete" stays false until
// snapshot_settle_seconds after mission start, so the dashboard never reads
// a half-loaded world as "everything else is gone".
class SentinelAssetSnapshot
{
    static bool IsComplete()
    {
        int settleMs = SentinelAssetIntelligenceSettings.Get().snapshot_settle_seconds * 1000;
        return GetGame().GetTime() - SentinelAssetIndex.StartMs() >= settleMs;
    }

    static void Write()
    {
        array<ref SentinelAssetRecord> assets = SentinelAssetIndex.Records();
        array<ref SentinelAssetRecord> departed = SentinelAssetIndex.TakeDeparted();

        FileHandle file = OpenFile(SentinelConstants.ASSETS_TMP_FILE, FileMode.WRITE);
        if (file == 0)
        {
            SentinelAssetIndex.RestoreDeparted(departed);
            Print(SentinelConstants.LOG_PREFIX + " assets.json write failed (tmp open)");
            return;
        }

        string complete = "false";
        if (IsComplete())
        {
            complete = "true";
        }

        FPrintln(file, "{");
        FPrintln(file, "  \"schema_version\": 1,");
        FPrintln(file, "  \"session_id\": \"" + Esc(SentinelEventStore.GetSessionId()) + "\",");
        FPrintln(file, "  \"generated_at\": \"" + SentinelEventStore.UtcTimestamp() + "\",");
        FPrintln(file, "  \"complete\": " + complete + ",");
        FPrintln(file, "  \"assets\": [");
        for (int i = 0; i < assets.Count(); i++)
        {
            SentinelAssetRecord rec = assets.Get(i);
            string comma = ",";
            if (i == assets.Count() - 1)
            {
                comma = "";
            }
            string line = "    {\"id\": \"" + Esc(rec.id) + "\", \"kind\": \"" + Esc(rec.kind) + "\", \"class_name\": \"" + Esc(rec.class_name) + "\"";
            line += ", \"identity_scope\": \"" + Esc(rec.scope) + "\", \"state\": \"" + Esc(rec.state) + "\"";
            line += ", \"position\": {\"x\": " + rec.pos[0].ToString() + ", \"y\": " + rec.pos[1].ToString() + ", \"z\": " + rec.pos[2].ToString() + "}";
            line += ", \"owner_status\": \"" + Esc(rec.owner_status) + "\", \"owner_player_id\": \"" + Esc(rec.owner_id) + "\"";
            line += ", \"owner_player_name\": \"" + Esc(rec.owner_name) + "\", \"owner_source\": \"" + Esc(rec.owner_source) + "\"";
            line += ", \"territory_member_ids\": " + StringList(rec.territory_member_ids) + "}" + comma;
            FPrintln(file, line);
        }
        FPrintln(file, "  ],");
        FPrintln(file, "  \"departed\": [");
        for (int j = 0; j < departed.Count(); j++)
        {
            SentinelAssetRecord gone = departed.Get(j);
            string goneComma = ",";
            if (j == departed.Count() - 1)
            {
                goneComma = "";
            }
            FPrintln(file, "    {\"id\": \"" + Esc(gone.id) + "\", \"kind\": \"" + Esc(gone.kind) + "\", \"state\": \"" + Esc(gone.state) + "\", \"superseded_by\": \"" + Esc(gone.superseded_by) + "\"}" + goneComma);
        }
        FPrintln(file, "  ]");
        FPrintln(file, "}");
        CloseFile(file);

        if (!CopyFile(SentinelConstants.ASSETS_TMP_FILE, SentinelConstants.ASSETS_FILE))
        {
            DeleteFile(SentinelConstants.ASSETS_FILE);
            if (!CopyFile(SentinelConstants.ASSETS_TMP_FILE, SentinelConstants.ASSETS_FILE))
            {
                SentinelAssetIndex.RestoreDeparted(departed);
                Print(SentinelConstants.LOG_PREFIX + " assets.json write failed (copy)");
                return;
            }
        }
        DeleteFile(SentinelConstants.ASSETS_TMP_FILE);
    }

    private static string Esc(string value)
    {
        return SentinelEventStore.EscapeJsonPublic(value);
    }

    private static string StringList(array<string> values)
    {
        string json = "[";
        if (values)
        {
            for (int i = 0; i < values.Count(); i++)
            {
                if (i > 0)
                {
                    json += ", ";
                }
                json += "\"" + Esc(values.Get(i)) + "\"";
            }
        }
        return json + "]";
    }
}
