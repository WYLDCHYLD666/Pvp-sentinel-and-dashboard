class SentinelJsonFileLoader<Class T>
{
    static bool LoadFile(string filename, out T data, out string errorMessage)
    {
        if (!FileExist(filename))
        {
            errorMessage = "File does not exist: " + filename;
            return false;
        }

        FileHandle handle = OpenFile(filename, FileMode.READ);
        if (handle == 0)
        {
            errorMessage = "Cannot open file: " + filename;
            return false;
        }

        string content;
        ReadFile(handle, content, 100000000);
        CloseFile(handle);

        JsonSerializer serializer = new JsonSerializer();
        return serializer.ReadFromString(data, content, errorMessage);
    }

    static bool SaveFile(string filename, T data, out string errorMessage)
    {
        string content;
        JsonSerializer serializer = new JsonSerializer();
        if (!serializer.WriteToString(data, true, content))
        {
            errorMessage = "Cannot serialize JSON data";
            return false;
        }

        FileHandle handle = OpenFile(filename, FileMode.WRITE);
        if (handle == 0)
        {
            errorMessage = "Cannot open file: " + filename;
            return false;
        }

        FPrint(handle, content);
        CloseFile(handle);
        return true;
    }

    static void JsonLoadFile(string filename, out T data)
    {
        string errorMessage;
        LoadFile(filename, data, errorMessage);
    }

    static void JsonSaveFile(string filename, T data)
    {
        string errorMessage;
        SaveFile(filename, data, errorMessage);
    }
}
