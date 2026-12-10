class SentinelUIJsonFileLoader<Class T>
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
}
