; ملف Inno Setup لتطبيق فندق بلس+ (ويندوز). يُشغَّل عبر build_setup.ps1
#define AppName "Fondoq Plus"
#define AppExe "hotel_desktop.exe"
#ifndef AppVersion
  #define AppVersion "1.0.0"
#endif
#define ReleaseDir "..\build\windows\x64\runner\Release"

[Setup]
AppId={{7C1F0B52-9D4E-4B8A-A2F3-5E6C9D1B4A87}
AppName={#AppName}
AppVersion={#AppVersion}
DefaultDirName={autopf}\{#AppName}
DefaultGroupName={#AppName}
UninstallDisplayIcon={app}\{#AppExe}
SetupIconFile=..\windows\runner\resources\app_icon.ico
OutputDir=output
OutputBaseFilename=FondoqPlusSetup
Compression=lzma2
SolidCompression=yes
ArchitecturesAllowed=x64compatible
ArchitecturesInstallIn64BitMode=x64compatible
; تثبيت لكل مستخدم دون الحاجة لصلاحيات المدير
PrivilegesRequired=lowest
DisableProgramGroupPage=yes

[Languages]
#if FileExists(CompilerPath + "Languages\Arabic.isl")
Name: "arabic"; MessagesFile: "compiler:Languages\Arabic.isl"
#endif
Name: "english"; MessagesFile: "compiler:Default.isl"

[Tasks]
Name: "desktopicon"; Description: "{cm:CreateDesktopIcon}"; GroupDescription: "{cm:AdditionalIcons}"

[Files]
; كل محتوى مجلد Release: البرنامج وملفات DLL ومجلد data
Source: "{#ReleaseDir}\*"; DestDir: "{app}"; Flags: ignoreversion recursesubdirs createallsubdirs; Excludes: "auth_credentials.json,server_config.txt"

; ملف قديم قد يحوي بيانات دخول صاحب البناء
[InstallDelete]
Type: files; Name: "{app}\auth_credentials.json"

[Icons]
Name: "{autoprograms}\فندق بلس"; Filename: "{app}\{#AppExe}"
Name: "{autodesktop}\فندق بلس"; Filename: "{app}\{#AppExe}"; Tasks: desktopicon

[Run]
Filename: "{app}\{#AppExe}"; Description: "{cm:LaunchProgram,{#AppName}}"; Flags: nowait postinstall skipifsilent
