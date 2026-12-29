!include "MUI2.nsh"
!include "nsDialogs.nsh"
!include "LogicLib.nsh"
!include "x64.nsh"

!define APP_NAME "Streamline"
!define APP_FULL_NAME "Streamline Internet Filter"
!define APP_VERSION "1.0.0"
!define APP_PUBLISHER "Streamline"
!define SERVICE_NAME "StreamlineFilterService"
!define UNINSTALL_KEY "Software\Microsoft\Windows\CurrentVersion\Uninstall\Streamline"

Name "${APP_FULL_NAME}"
OutFile "/home/ubuntu/repos/streamline/dist/StreamlineSetup.exe"
InstallDir "$PROGRAMFILES64\Streamline"
InstallDirRegKey HKLM "Software\Streamline" "InstallDir"
RequestExecutionLevel admin
Unicode True
SetCompressor /SOLID lzma

; Icon for installer and uninstaller
!define MUI_ICON "/home/ubuntu/repos/streamline/assets/streamline.ico"
!define MUI_UNICON "/home/ubuntu/repos/streamline/assets/streamline.ico"
!define MUI_ABORTWARNING
!define MUI_FINISHPAGE_RUN "$INSTDIR\Streamline.exe"
!define MUI_FINISHPAGE_RUN_TEXT "Launch Streamline status icon in system tray"

; Variables for Admin Panel configuration page
Var Dialog
Var LblIntro
Var LblUrl
Var TxtUrl
Var LblKey
Var TxtKey
Var AdminUrl
Var ApiKey

; Pages
!insertmacro MUI_PAGE_WELCOME
Page custom AdminConfigPageCreate AdminConfigPageLeave
!insertmacro MUI_PAGE_DIRECTORY
!insertmacro MUI_PAGE_INSTFILES
!insertmacro MUI_PAGE_FINISH

!insertmacro MUI_UNPAGE_CONFIRM
!insertmacro MUI_UNPAGE_INSTFILES
!insertmacro MUI_UNPAGE_FINISH

!insertmacro MUI_LANGUAGE "English"

Function .onInit
  ${If} ${RunningX64}
    SetRegView 64
  ${EndIf}
  StrCpy $AdminUrl ""
  StrCpy $ApiKey ""
FunctionEnd

Function AdminConfigPageCreate
  !insertmacro MUI_HEADER_TEXT "Remote Admin Console Setup" "Connect this Windows 11 PC to your Streamline Admin Panel."
  nsDialogs::Create 1018
  Pop $Dialog
  ${If} $Dialog == error
    Abort
  ${EndIf}

  ${NSD_CreateLabel} 0 0 100% 28u "Enter the Admin Panel URL and API Key from your Streamline web dashboard (Devices page). You can also change these later from the Streamline tray icon."
  Pop $LblIntro

  ${NSD_CreateLabel} 0 36u 100% 12u "Admin Panel URL (e.g. https://yourdomain.com/streamline):"
  Pop $LblUrl

  ${NSD_CreateText} 0 50u 100% 14u "$AdminUrl"
  Pop $TxtUrl

  ${NSD_CreateLabel} 0 74u 100% 12u "API Key:"
  Pop $LblKey

  ${NSD_CreateText} 0 88u 100% 14u "$ApiKey"
  Pop $TxtKey

  nsDialogs::Show
FunctionEnd

Function AdminConfigPageLeave
  ${NSD_GetText} $TxtUrl $AdminUrl
  ${NSD_GetText} $TxtKey $ApiKey
FunctionEnd

Section "Install Streamline" SecMain
  SetOutPath "$INSTDIR"

  ; Stop previous installation cleanly if upgrading
  DetailPrint "Stopping any previous Streamline processes..."
  nsExec::ExecToLog 'taskkill /F /IM Streamline.exe'
  nsExec::ExecToLog 'net stop ${SERVICE_NAME}'
  nsExec::ExecToLog 'sc.exe delete ${SERVICE_NAME}'
  Sleep 1500

  ; Copy binaries
  File "/home/ubuntu/repos/streamline/build/win-x64/Streamline.Service.exe"
  File "/home/ubuntu/repos/streamline/build/win-x64/Streamline.exe"
  File "/home/ubuntu/repos/streamline/assets/streamline.ico"

  ; Save configuration if provided in wizard
  ${If} $AdminUrl != ""
    DetailPrint "Saving Admin Panel configuration..."
    nsExec::ExecToLog '"$INSTDIR\Streamline.Service.exe" --write-config "$AdminUrl" "$ApiKey"'
  ${EndIf}

  ; Install and trust local Root CA for HTTPS URL & Content-Type inspection
  DetailPrint "Installing Streamline HTTPS Root Certificate..."
  nsExec::ExecToLog '"$INSTDIR\Streamline.Service.exe" --install-cert'

  ; Register and start Windows Service
  DetailPrint "Installing Streamline background Windows Service..."
  nsExec::ExecToLog 'sc.exe create ${SERVICE_NAME} binPath= "\"$INSTDIR\Streamline.Service.exe\"" start= auto DisplayName= "${APP_FULL_NAME}"'
  nsExec::ExecToLog 'sc.exe description ${SERVICE_NAME} "Streamline real-time URL and Content-Type internet filter service."'
  nsExec::ExecToLog 'sc.exe failure ${SERVICE_NAME} reset= 86400 actions= restart/5000/restart/5000/restart/10000'
  nsExec::ExecToLog 'sc.exe start ${SERVICE_NAME}'

  ; Auto-start tray app on login
  WriteRegStr HKLM "Software\Microsoft\Windows\CurrentVersion\Run" "StreamlineTray" '"$INSTDIR\Streamline.exe"'

  ; Start Menu shortcuts
  CreateDirectory "$SMPROGRAMS\Streamline"
  CreateShortCut "$SMPROGRAMS\Streamline\Streamline.lnk" "$INSTDIR\Streamline.exe" "" "$INSTDIR\streamline.ico"
  CreateShortCut "$SMPROGRAMS\Streamline\Uninstall Streamline.lnk" "$INSTDIR\Uninstall.exe" "" "$INSTDIR\streamline.ico"

  ; Write uninstaller & Add/Remove Programs metadata
  WriteUninstaller "$INSTDIR\Uninstall.exe"
  WriteRegStr HKLM "Software\Streamline" "InstallDir" "$INSTDIR"
  WriteRegStr HKLM "${UNINSTALL_KEY}" "DisplayName" "${APP_FULL_NAME}"
  WriteRegStr HKLM "${UNINSTALL_KEY}" "DisplayVersion" "${APP_VERSION}"
  WriteRegStr HKLM "${UNINSTALL_KEY}" "Publisher" "${APP_PUBLISHER}"
  WriteRegStr HKLM "${UNINSTALL_KEY}" "DisplayIcon" "$INSTDIR\streamline.ico"
  WriteRegStr HKLM "${UNINSTALL_KEY}" "UninstallString" '"$INSTDIR\Uninstall.exe"'
  WriteRegDWORD HKLM "${UNINSTALL_KEY}" "NoModify" 1
  WriteRegDWORD HKLM "${UNINSTALL_KEY}" "NoRepair" 1
SectionEnd

Section "Uninstall"
  ${If} ${RunningX64}
    SetRegView 64
  ${EndIf}

  DetailPrint "Stopping Streamline..."
  nsExec::ExecToLog 'taskkill /F /IM Streamline.exe'
  nsExec::ExecToLog 'net stop ${SERVICE_NAME}'
  nsExec::ExecToLog 'sc.exe delete ${SERVICE_NAME}'
  Sleep 1500

  DetailPrint "Restoring Windows proxy settings and removing Root Certificate..."
  nsExec::ExecToLog '"$INSTDIR\Streamline.Service.exe" --uninstall-cert'

  DeleteRegValue HKLM "Software\Microsoft\Windows\CurrentVersion\Run" "StreamlineTray"
  DeleteRegKey HKLM "${UNINSTALL_KEY}"
  DeleteRegKey HKLM "Software\Streamline"

  Delete "$SMPROGRAMS\Streamline\Streamline.lnk"
  Delete "$SMPROGRAMS\Streamline\Uninstall Streamline.lnk"
  RMDir "$SMPROGRAMS\Streamline"

  Delete "$INSTDIR\Streamline.Service.exe"
  Delete "$INSTDIR\Streamline.exe"
  Delete "$INSTDIR\streamline.ico"
  Delete "$INSTDIR\Uninstall.exe"
  RMDir "$INSTDIR"
SectionEnd
